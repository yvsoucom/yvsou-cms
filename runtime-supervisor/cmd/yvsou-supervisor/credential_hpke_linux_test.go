// SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

//go:build linux

package main

import (
	"crypto/aes"
	"crypto/cipher"
	"crypto/ecdh"
	"crypto/rand"
	"encoding/base64"
	"encoding/hex"
	"testing"
)

func sealTestCredentialEnvelope(t *testing.T, recipient *ecdh.PrivateKey, req request, keyID string, plaintext []byte) credentialEnvelope {
	t.Helper()
	ephemeral, err := ecdh.X25519().GenerateKey(rand.Reader)
	if err != nil {
		t.Fatal(err)
	}
	enc := ephemeral.PublicKey().Bytes()
	dh, err := ephemeral.ECDH(recipient.PublicKey())
	if err != nil {
		t.Fatal(err)
	}
	kemSuite := hpkeKEMSuiteID()
	eaePRK := hpkeLabeledExtract(kemSuite, nil, "eae_prk", dh)
	kemContext := append(append([]byte{}, enc...), recipient.PublicKey().Bytes()...)
	shared, err := hpkeLabeledExpand(kemSuite, eaePRK, "shared_secret", kemContext, 32)
	if err != nil {
		t.Fatal(err)
	}
	key, nonce, err := hpkeKeySchedule(shared, []byte(hpkeInfo))
	if err != nil {
		t.Fatal(err)
	}
	aad, err := credentialAAD(req, keyID)
	if err != nil {
		t.Fatal(err)
	}
	block, err := aes.NewCipher(key)
	if err != nil {
		t.Fatal(err)
	}
	aead, err := cipher.NewGCM(block)
	if err != nil {
		t.Fatal(err)
	}
	return credentialEnvelope{
		KeyID: keyID,
		Enc: base64.RawURLEncoding.EncodeToString(enc),
		Ciphertext: base64.RawURLEncoding.EncodeToString(aead.Seal(nil, nonce, plaintext, aad)),
	}
}

func TestOpenCredentialEnvelopeAuthenticatesBoundContext(t *testing.T) {
	recipient, err := ecdh.X25519().GenerateKey(rand.Reader)
	if err != nil {
		t.Fatal(err)
	}
	req := request{
		Protocol: 1,
		RequestID: "123e4567-e89b-42d3-a456-426614174010",
		IdempotencyKey: "123e4567-e89b-42d3-a456-426614174011",
		Operation: "deliver_database_credential",
		PluginID: "EduPlugin",
		Generation: 8,
		PackageDigest: "aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa",
		CredentialVersion: 3,
		CredentialKeyID: "credential-2026",
	}
	plaintext := []byte(`{"database":"edu","password":"never-log-this"}`)
	envelope := sealTestCredentialEnvelope(t, recipient, req, "credential-2026", plaintext)
	opened, err := openCredentialEnvelope(recipient, req, envelope)
	if err != nil {
		t.Fatalf("expected envelope to open: %v", err)
	}
	if string(opened) != string(plaintext) {
		t.Fatal("opened credential payload mismatch")
	}
	req.Generation++
	if _, err := openCredentialEnvelope(recipient, req, envelope); err == nil {
		t.Fatal("expected generation substitution to fail authentication")
	}
	envelope.KeyID = "other-key"
	if _, err := openCredentialEnvelope(recipient, req, envelope); err == nil {
		t.Fatal("expected key ID substitution to fail authentication")
	}
}

 
// Test the DHKEM(X25519, HKDF-SHA256) decapsulation output against RFC 9180
// Appendix A.1.1. The production suite uses AES-256-GCM, while this KEM
// component is identical across the RFC's AEAD suite selections.
func TestDHKEMX25519MatchesRFC9180AppendixA1(t *testing.T) {
	recipientSecret, err := hex.DecodeString("4612c550263fc8ad58375df3f557aac531d26850903e55a9f23f21d8534e8ac8")
	if err != nil { t.Fatal(err) }
	enc, err := hex.DecodeString("37fda3567bdbd628e88668c3c8d7e97d1d1253b6d4ea6d44c150f741f1bf4431")
	if err != nil { t.Fatal(err) }
	expected, err := hex.DecodeString("fe0e18c9f024ce43799ae393c7e8fe8fce9d218875e8227b0187c04e7d2ea1fc")
	if err != nil { t.Fatal(err) }
	recipient, err := ecdh.X25519().NewPrivateKey(recipientSecret)
	if err != nil { t.Fatal(err) }
	ephemeralPublic, err := ecdh.X25519().NewPublicKey(enc)
	if err != nil { t.Fatal(err) }
	dh, err := recipient.ECDH(ephemeralPublic)
	if err != nil { t.Fatal(err) }
	eaePRK := hpkeLabeledExtract(hpkeKEMSuiteID(), nil, "eae_prk", dh)
	kemContext := append(append([]byte{}, enc...), recipient.PublicKey().Bytes()...)
	actual, err := hpkeLabeledExpand(hpkeKEMSuiteID(), eaePRK, "shared_secret", kemContext, 32)
	if err != nil { t.Fatal(err) }
	if string(actual) != string(expected) {
		t.Fatalf("DHKEM shared secret mismatch: got %x, want %x", actual, expected)
	}
}

 
func TestHPKEKeyScheduleMatchesRFC9180AppendixA1(t *testing.T) {
	shared, err := hex.DecodeString("fe0e18c9f024ce43799ae393c7e8fe8fce9d218875e8227b0187c04e7d2ea1fc")
	if err != nil { t.Fatal(err) }
	info, err := hex.DecodeString("4f6465206f6e65206120477265656369616e2055726e")
	if err != nil { t.Fatal(err) }
	expectedKey, err := hex.DecodeString("4531685d41d65f03dc48f6b8302c05b0")
	if err != nil { t.Fatal(err) }
	expectedNonce, err := hex.DecodeString("56d890e5accaaf011cff4b7d")
	if err != nil { t.Fatal(err) }
	key, nonce, err := hpkeKeyScheduleWithAEAD(shared, info, 1, 16)
	if err != nil { t.Fatal(err) }
	if string(key) != string(expectedKey) || string(nonce) != string(expectedNonce) {
		t.Fatalf("RFC HPKE key schedule mismatch: key=%x nonce=%x", key, nonce)
	}
}

func TestOpenCredentialEnvelopeMatchesIndependentRFC9180Vector(t *testing.T) {
	recipientSecret := make([]byte, 32)
	for i := range recipientSecret {
		recipientSecret[i] = 0x11
	}
	recipient, err := ecdh.X25519().NewPrivateKey(recipientSecret)
	if err != nil {
		t.Fatal(err)
	}
	req := request{
		Protocol: 1,
		RequestID: "123e4567-e89b-42d3-a456-426614174010",
		IdempotencyKey: "123e4567-e89b-42d3-a456-426614174011",
		Operation: "deliver_database_credential",
		PluginID: "EduPlugin",
		Generation: 8,
		PackageDigest: "aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa",
		CredentialVersion: 3,
	}
	envelope := credentialEnvelope{
		KeyID: "credential-2026",
		Enc: "D6poTtKIZ7l_Smot7l34zpdOdrcBjj8iocTPJnhXDyA",
		Ciphertext: "yQTY3rByNG5jia0skY07PE0Mpv-0Cpl4vn2LsS-IArB6yQSUv5J_exRub117gJOTQYJcyCio5kfUclgiE-4",
	}
	plaintext, err := openCredentialEnvelope(recipient, req, envelope)
	if err != nil {
		t.Fatalf("independent RFC 9180 vector failed to decrypt: %v", err)
	}
	if string(plaintext) != `{"database":"edu","password":"fixture-secret"}` {
		t.Fatalf("unexpected plaintext: %q", plaintext)
	}
}
