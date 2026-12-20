// SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

//go:build linux

package main

import (
	"crypto/ed25519"
	"crypto/ecdh"
	"crypto/rand"
	"encoding/base64"
	"encoding/json"
	"os"
	"path/filepath"
	"strings"
	"testing"
)

func validRequest() request {
	return request{
		Protocol: protocolVersion,
		RequestID: "123e4567-e89b-42d3-a456-426614174000",
		Operation: "inspect",
		PluginID: "DemoPlugin",
		Generation: 2,
		PackageDigest: strings.Repeat("a", 64),
	}
}

func TestDecodeRequestAcceptsBoundedInspect(t *testing.T) {
	raw, err := json.Marshal(validRequest())
	if err != nil { t.Fatal(err) }
	got, err := decodeRequest(raw)
	if err != nil { t.Fatalf("expected valid request: %v", err) }
	if got.PluginID != "DemoPlugin" || got.Generation != 2 { t.Fatalf("unexpected request: %#v", got) }
}

func TestDecodeRequestRejectsCaseVariantFieldNames(t *testing.T) {
	base := `{"protocol":1,"request_id":"123e4567-e89b-42d3-a456-426614174000","operation":"inspect","plugin_id":"DemoPlugin","generation":2,"package_digest":"aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa"}`
	for _, raw := range []string{
		strings.Replace(base, `"protocol":1`, `"Protocol":1`, 1),
		strings.Replace(base, `"generation":2`, `"generation":2,"Generation":3`, 1),
	} {
		if _, err := decodeRequest([]byte(raw)); err == nil {
			t.Fatalf("accepted non-canonical field spelling: %s", raw)
		}
	}
}

func TestDecodeRequestRejectsNullFields(t *testing.T) {
	base := `{"protocol":1,"request_id":"123e4567-e89b-42d3-a456-426614174000","operation":"inspect","plugin_id":"DemoPlugin","generation":2,"package_digest":"aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa"}`
	for _, raw := range []string{
		strings.Replace(base, `"generation":2`, `"generation":null`, 1),
		strings.Replace(base, `"operation":"inspect"`, `"operation":null`, 1),
	} {
		if _, err := decodeRequest([]byte(raw)); err == nil {
			t.Fatalf("accepted null request field: %s", raw)
		}
	}
}

func TestDecodeRequestRejectsUnknownFieldsAndTrailingJSON(t *testing.T) {
	base := `{"protocol":1,"request_id":"123e4567-e89b-42d3-a456-426614174000","operation":"inspect","plugin_id":"DemoPlugin","generation":2,"package_digest":"aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa"}`
	for _, raw := range []string{
		strings.TrimSuffix(base, "}") + `,"shell":"id"}`,
		base + `{}`,
		strings.Replace(base, `"generation":2`, `"generation":2,"generation":3`, 1),
	} {
		if _, err := decodeRequest([]byte(raw)); err == nil { t.Fatalf("accepted invalid request: %s", raw) }
	}
}

func TestDecodeRequestRejectsMutatingOperationWithoutIdempotency(t *testing.T) {
	req := validRequest()
	req.Operation = "provision"
	req.ManifestDigest = strings.Repeat("b", 64)
	raw, _ := json.Marshal(req)
	if _, err := decodeRequest(raw); err == nil { t.Fatal("provision without idempotency key was accepted") }
}

func TestDecodeRequestRejectsInvalidChallenge(t *testing.T) {
	req := validRequest()
	req.Operation = "verify"
	req.IdempotencyKey = "123e4567-e89b-42d3-a456-426614174001"
	req.CredentialVersion = 1
	req.Challenge = base64.RawURLEncoding.EncodeToString([]byte("too short"))
	raw, _ := json.Marshal(req)
	if _, err := decodeRequest(raw); err == nil { t.Fatal("invalid challenge was accepted") }
}

func TestDecodeRequestAcceptsOnlyBoundedCredentialEnvelope(t *testing.T) {
	req := validRequest()
	req.Operation = "deliver_database_credential"
	req.IdempotencyKey = "123e4567-e89b-42d3-a456-426614174001"
	req.CredentialVersion = 2
	req.CredentialKeyID = "credential-2026"
	req.CredentialEnc = base64.RawURLEncoding.EncodeToString(make([]byte, 32))
	req.CredentialCiphertext = base64.RawURLEncoding.EncodeToString(make([]byte, 32))
	raw, err := json.Marshal(req)
	if err != nil { t.Fatal(err) }
	if _, err := decodeRequest(raw); err != nil { t.Fatalf("valid envelope fields rejected: %v", err) }

	req.CredentialEnc = "not-base64url"
	raw, _ = json.Marshal(req)
	if _, err := decodeRequest(raw); err == nil { t.Fatal("malformed encapsulated key accepted") }

	req.CredentialEnc = base64.RawURLEncoding.EncodeToString(make([]byte, 32))
	req.CredentialVersion = 0
	raw, _ = json.Marshal(req)
	if _, err := decodeRequest(raw); err == nil { t.Fatal("zero credential version accepted") }
}

func TestLoadPrivateKeyRejectsSymlinksAndHardlinks(t *testing.T) {
	if os.Geteuid() != 0 {
		t.Skip("root-owned key files are required")
	}
	dir := t.TempDir()
	keyPath := filepath.Join(dir, "signing-key")
	key := make([]byte, 32)
	if _, err := rand.Read(key); err != nil {
		t.Fatal(err)
	}
	if err := os.WriteFile(keyPath, key, 0600); err != nil {
		t.Fatal(err)
	}
	if _, err := loadPrivateKey(keyPath); err != nil {
		t.Fatalf("valid root-owned key rejected: %v", err)
	}

	linkPath := filepath.Join(dir, "key-link")
	if err := os.Symlink(keyPath, linkPath); err != nil {
		t.Fatal(err)
	}
	if _, err := loadPrivateKey(linkPath); err == nil {
		t.Fatal("symlinked key file was accepted")
	}

	hardlinkPath := filepath.Join(dir, "key-hardlink")
	if err := os.Link(keyPath, hardlinkPath); err != nil {
		t.Fatal(err)
	}
	if _, err := loadPrivateKey(keyPath); err == nil {
		t.Fatal("hard-linked key file was accepted")
	}
}

func TestLoadPrivateKeyRejectsWritableParent(t *testing.T) {
	if os.Geteuid() != 0 {
		t.Skip("root-owned key directories are required")
	}
	dir := t.TempDir()
	if err := os.Chmod(dir, 0777); err != nil {
		t.Fatal(err)
	}
	keyPath := filepath.Join(dir, "signing-key")
	if err := os.WriteFile(keyPath, make([]byte, 32), 0600); err != nil {
		t.Fatal(err)
	}
	if _, err := loadPrivateKey(keyPath); err == nil {
		t.Fatal("group/world-writable key parent was accepted")
	}
}

func TestSupervisorSignsFailClosedResponse(t *testing.T) {
	if os.Geteuid() != 0 {
		t.Skip("root-owned journal is required")
	}
	dir := t.TempDir()
	if err := os.Chmod(dir, 0700); err != nil {
		t.Fatal(err)
	}
	journal, err := openOperationJournal(dir)
	if err != nil {
		t.Fatal(err)
	}
	defer journal.Close()

	publicKey, privateKey, err := ed25519.GenerateKey(rand.Reader)
	if err != nil {
		t.Fatal(err)
	}
	s := &server{
		allowedUID: 1000,
		keyID: "test-key",
		privateKey: privateKey,
		instanceID: "test-instance",
		journal: journal,
	}
	resp := s.respond(validRequest())
	if resp.Status != "not_found" {
		t.Fatalf("inspect must not imply an existing runtime: %s", resp.Status)
	}
	sig, err := base64.RawURLEncoding.DecodeString(resp.Signature)
	if err != nil {
		t.Fatal(err)
	}
	unsigned := resp
	unsigned.Signature = ""
	raw, err := json.Marshal(unsigned)
	if err != nil {
		t.Fatal(err)
	}
	var fields map[string]any
	if err := json.Unmarshal(raw, &fields); err != nil {
		t.Fatal(err)
	}
	delete(fields, "signature")
	canonical, err := json.Marshal(fields)
	if err != nil {
		t.Fatal(err)
	}
	if !ed25519.Verify(publicKey, canonical, sig) {
		t.Fatal("response signature did not verify")
	}

	mutation := validRequest()
	mutation.Operation = "provision"
	mutation.IdempotencyKey = "123e4567-e89b-42d3-a456-426614174020"
	mutation.ManifestDigest = strings.Repeat("b", 64)
	first := s.respond(mutation)
	second := s.respond(mutation)
	if first.Status != "unavailable" || second.Status != "unavailable" {
		t.Fatalf("mutations must remain unavailable across exact retries: %s / %s", first.Status, second.Status)
	}
	if _, exists := journal.Lookup(mutation.PluginID); exists {
		t.Fatal("unavailable provision must not become a completed generation")
	}
}


func TestSupervisorInstanceIDPersistsAcrossRestarts(t *testing.T) {
	if os.Geteuid() != 0 {
		t.Skip("root-owned supervisor state is required")
	}
	dir, err := os.MkdirTemp("", "yvsou-supervisor-state-")
	if err != nil { t.Fatal(err) }
	defer os.RemoveAll(dir)
	if err := os.Chmod(dir, 0700); err != nil { t.Fatal(err) }
	first, err := loadOrCreateInstanceID(dir)
	if err != nil { t.Fatalf("create identity: %v", err) }
	second, err := loadOrCreateInstanceID(dir)
	if err != nil { t.Fatalf("reload identity: %v", err) }
	if first != second { t.Fatal("supervisor identity changed across restart") }
	info, err := os.Lstat(filepath.Join(dir, "instance-id"))
	if err != nil { t.Fatal(err) }
	if info.Mode().Perm() != 0600 { t.Fatalf("identity file mode is %o", info.Mode().Perm()) }
}

func TestSupervisorStateRejectsSymlinkDirectory(t *testing.T) {
	if os.Geteuid() != 0 {
		t.Skip("root-owned supervisor state is required")
	}
	dir, err := os.MkdirTemp("", "yvsou-supervisor-state-")
	if err != nil { t.Fatal(err) }
	defer os.RemoveAll(dir)
	link := dir + "-link"
	if err := os.Symlink(dir, link); err != nil { t.Fatal(err) }
	defer os.Remove(link)
	if _, err := loadOrCreateInstanceID(link); err == nil {
		t.Fatal("symlink state directory was accepted")
	}
}


func TestSupervisorInstanceIDRejectsUnsafeIdentityFiles(t *testing.T) {
	if os.Geteuid() != 0 {
		t.Skip("root-owned supervisor state is required")
	}
	t.Run("symlink", func(t *testing.T) {
		dir := t.TempDir()
		if err := os.Chmod(dir, 0700); err != nil {
			t.Fatal(err)
		}
		target := filepath.Join(dir, "target")
		if err := os.WriteFile(target, []byte(strings.Repeat("a", 32)+"\n"), 0600); err != nil {
			t.Fatal(err)
		}
		if err := os.Symlink(target, filepath.Join(dir, "instance-id")); err != nil {
			t.Fatal(err)
		}
		if _, err := loadOrCreateInstanceID(dir); err == nil {
			t.Fatal("symlinked identity file was accepted")
		}
	})
	t.Run("hardlink", func(t *testing.T) {
		dir := t.TempDir()
		if err := os.Chmod(dir, 0700); err != nil {
			t.Fatal(err)
		}
		path := filepath.Join(dir, "instance-id")
		if err := os.WriteFile(path, []byte(strings.Repeat("a", 32)+"\n"), 0600); err != nil {
			t.Fatal(err)
		}
		if err := os.Link(path, filepath.Join(dir, "identity-copy")); err != nil {
			t.Fatal(err)
		}
		if _, err := loadOrCreateInstanceID(dir); err == nil {
			t.Fatal("hard-linked identity file was accepted")
		}
	})
	t.Run("permissive-mode", func(t *testing.T) {
		dir := t.TempDir()
		if err := os.Chmod(dir, 0700); err != nil {
			t.Fatal(err)
		}
		path := filepath.Join(dir, "instance-id")
		if err := os.WriteFile(path, []byte(strings.Repeat("a", 32)+"\n"), 0644); err != nil {
			t.Fatal(err)
		}
		if _, err := loadOrCreateInstanceID(dir); err == nil {
			t.Fatal("permissive identity file mode was accepted")
		}
	})
}

func TestCanonicalResponseBytesSortsFieldsAndIncludesCredentialVersion(t *testing.T) {
	resp := response{
		Protocol: 1,
		RequestID: "123e4567-e89b-42d3-a456-426614174000",
		Status: "unavailable",
		PluginID: "DemoPlugin",
		Generation: 2,
		PackageDigest: strings.Repeat("a", 64),
		CredentialVersion: 9,
		SupervisorInstanceID: "runtime-1",
		ObservedAt: "2026-12-20T00:00:00Z",
		KeyID: "primary-2026",
		Signature: "signature",
	}
	raw, err := canonicalResponseBytes(resp)
	if err != nil {
		t.Fatal(err)
	}
	if !strings.HasPrefix(string(raw), `{"credential_version":9,`) {
		t.Fatalf("response JSON is not canonical or omitted credential version: %s", raw)
	}
	if strings.Index(string(raw), `"generation"`) > strings.Index(string(raw), `"key_id"`) {
		t.Fatalf("response keys are not lexicographically ordered: %s", raw)
	}
}

func TestCredentialRequestDecryptsButNeverAcknowledgesWithoutBroker(t *testing.T) {
	if os.Geteuid() != 0 {
		t.Skip("root-owned journal is required")
	}
	dir := t.TempDir()
	if err := os.Chmod(dir, 0700); err != nil {
		t.Fatal(err)
	}
	journal, err := openOperationJournal(dir)
	if err != nil {
		t.Fatal(err)
	}
	defer journal.Close()

	provision := request{
		Protocol: 1,
		RequestID: "123e4567-e89b-42d3-a456-426614174030",
		IdempotencyKey: "123e4567-e89b-42d3-a456-426614174031",
		Operation: "provision",
		PluginID: "DemoPlugin",
		Generation: 2,
		PackageDigest: strings.Repeat("a", 64),
		ManifestDigest: strings.Repeat("b", 64),
	}
	if _, _, err := journal.Begin(provision); err != nil {
		t.Fatal(err)
	}
	if err := journal.Complete(provision.IdempotencyKey, "ok"); err != nil {
		t.Fatal(err)
	}

	recipient, err := ecdh.X25519().GenerateKey(rand.Reader)
	if err != nil {
		t.Fatal(err)
	}
	req := request{
		Protocol: 1,
		RequestID: "123e4567-e89b-42d3-a456-426614174032",
		IdempotencyKey: "123e4567-e89b-42d3-a456-426614174033",
		Operation: "deliver_database_credential",
		PluginID: "DemoPlugin",
		Generation: 2,
		PackageDigest: strings.Repeat("a", 64),
		CredentialVersion: 4,
		CredentialKeyID: "credential-2026",
	}
	plaintext := []byte(`{"driver":"mysql","username":"runtime","password":"must-not-persist"}`)
	envelope := sealTestCredentialEnvelope(t, recipient, req, req.CredentialKeyID, plaintext)
	req.CredentialEnc = envelope.Enc
	req.CredentialCiphertext = envelope.Ciphertext

	_, signingKey, err := ed25519.GenerateKey(rand.Reader)
	if err != nil {
		t.Fatal(err)
	}
	s := &server{
		keyID: "test-key",
		privateKey: signingKey,
		instanceID: "test-instance",
		credentialPrivateKeys: map[string]*ecdh.PrivateKey{req.CredentialKeyID: recipient},
		journal: journal,
	}
	resp := s.respond(req)
	if resp.Status != "unavailable" {
		t.Fatalf("valid envelope must remain unavailable without a broker: %s", resp.Status)
	}
	state, exists := journal.Lookup(req.PluginID)
	if !exists || state.CredentialVersion != 0 {
		t.Fatalf("decryption must not acknowledge credential installation: %#v", state)
	}
	record, exists := journal.state.Records[req.IdempotencyKey]
	if !exists || record.Status != "unavailable" || record.CredentialDigest == "" {
		t.Fatalf("encrypted request was not durably journaled as unavailable: %#v", record)
	}
	journalBytes, err := os.ReadFile(filepath.Join(dir, "journal.json"))
	if err != nil {
		t.Fatal(err)
	}
	if strings.Contains(string(journalBytes), "must-not-persist") || strings.Contains(string(journalBytes), string(plaintext)) {
		t.Fatal("plaintext credential appeared in durable journal")
	}
}
