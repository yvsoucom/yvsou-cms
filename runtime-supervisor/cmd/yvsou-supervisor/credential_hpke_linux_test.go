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
