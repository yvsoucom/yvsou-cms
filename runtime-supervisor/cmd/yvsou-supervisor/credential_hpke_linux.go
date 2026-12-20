// SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

//go:build linux

package main

import (
	"crypto/aes"
	"crypto/cipher"
	"crypto/ecdh"
	"crypto/hmac"
	"crypto/sha256"
	"encoding/base64"
	"encoding/json"
	"errors"
)

const hpkeInfo = "YVSOU-CMS plugin credential delivery v1"

type credentialEnvelope struct {
	KeyID      string `json:"key_id"`
	Enc        string `json:"enc"`
	Ciphertext string `json:"ciphertext"`
}

func zeroCredentialBytes(value []byte) {
	for i := range value {
		value[i] = 0
	}
}

func hpkeSuiteID() []byte {
	return hpkeSuiteIDForAEAD(2)
}

func hpkeSuiteIDForAEAD(aeadID byte) []byte {
	return []byte{'H', 'P', 'K', 'E', 0, 0x20, 0, 1, 0, aeadID}
}

func hpkeKEMSuiteID() []byte {
	return []byte{'K', 'E', 'M', 0, 0x20}
}

func hpkeLabeledExtract(suiteID, salt []byte, label string, ikm []byte) []byte {
	input := make([]byte, 0, len("HPKE-v1")+len(suiteID)+len(label)+len(ikm))
	input = append(input, "HPKE-v1"...)
	input = append(input, suiteID...)
	input = append(input, label...)
	input = append(input, ikm...)
	if len(salt) == 0 {
		salt = make([]byte, sha256.Size)
	}
	mac := hmac.New(sha256.New, salt)
	_, _ = mac.Write(input)
	return mac.Sum(nil)
}

func hpkeLabeledExpand(suiteID, prk []byte, label string, info []byte, length int) ([]byte, error) {
	if length < 0 || length > 255*sha256.Size || length > 65535 {
		return nil, errors.New("invalid HPKE output length")
	}
	labeledInfo := make([]byte, 0, 2+len("HPKE-v1")+len(suiteID)+len(label)+len(info))
	labeledInfo = append(labeledInfo, byte(length>>8), byte(length))
	labeledInfo = append(labeledInfo, "HPKE-v1"...)
	labeledInfo = append(labeledInfo, suiteID...)
	labeledInfo = append(labeledInfo, label...)
	labeledInfo = append(labeledInfo, info...)

	var output, previous []byte
	blocks := (length + sha256.Size - 1) / sha256.Size
	for i := 1; i <= blocks; i++ {
		mac := hmac.New(sha256.New, prk)
		_, _ = mac.Write(previous)
		_, _ = mac.Write(labeledInfo)
		_, _ = mac.Write([]byte{byte(i)})
		previous = mac.Sum(nil)
		output = append(output, previous...)
	}
	return output[:length], nil
}

func hpkeKeySchedule(sharedSecret, info []byte) ([]byte, []byte, error) {
	return hpkeKeyScheduleWithAEAD(sharedSecret, info, 2, 32)
}

func hpkeKeyScheduleWithAEAD(sharedSecret, info []byte, aeadID byte, keyLength int) ([]byte, []byte, error) {
	suiteID := hpkeSuiteIDForAEAD(aeadID)
	pskIDHash := hpkeLabeledExtract(suiteID, nil, "psk_id_hash", nil)
	infoHash := hpkeLabeledExtract(suiteID, nil, "info_hash", info)
	context := append([]byte{0}, pskIDHash...)
	context = append(context, infoHash...)
	secret := hpkeLabeledExtract(suiteID, sharedSecret, "secret", nil)
	key, err := hpkeLabeledExpand(suiteID, secret, "key", context, keyLength)
	if err != nil {
		return nil, nil, err
	}
	nonce, err := hpkeLabeledExpand(suiteID, secret, "base_nonce", context, 12)
	return key, nonce, err
}

func credentialAAD(req request, keyID string) ([]byte, error) {
	value := map[string]any{
		"protocol": req.Protocol,
		"request_id": req.RequestID,
		"idempotency_key": req.IdempotencyKey,
		"plugin_id": req.PluginID,
		"generation": req.Generation,
		"package_digest": req.PackageDigest,
		"credential_version": req.CredentialVersion,
		"key_id": keyID,
	}
	return json.Marshal(value)
}

// openCredentialEnvelope implements RFC 9180 base-mode HPKE using
// DHKEM(X25519, HKDF-SHA256), HKDF-SHA256, and AES-256-GCM (sequence zero).
// The caller must validate the request and its authenticated Core peer first.
func openCredentialEnvelope(privateKey *ecdh.PrivateKey, req request, envelope credentialEnvelope) ([]byte, error) {
	if privateKey == nil || req.Operation != "deliver_database_credential" || req.CredentialVersion < 1 || req.CredentialVersion > maxSafeInteger || req.IdempotencyKey == "" || req.CredentialKeyID != envelope.KeyID || !keyIDPattern.MatchString(envelope.KeyID) ||
		len(envelope.Enc) > 128 || len(envelope.Ciphertext) < 24 || len(envelope.Ciphertext) > maxFrame {
		return nil, errors.New("invalid credential envelope")
	}
	enc, err := base64.RawURLEncoding.DecodeString(envelope.Enc)
	if err != nil || len(enc) != 32 || base64.RawURLEncoding.EncodeToString(enc) != envelope.Enc {
		return nil, errors.New("invalid HPKE encapsulated key")
	}
	ciphertext, err := base64.RawURLEncoding.DecodeString(envelope.Ciphertext)
	if err != nil || len(ciphertext) < 16 || base64.RawURLEncoding.EncodeToString(ciphertext) != envelope.Ciphertext {
		return nil, errors.New("invalid HPKE ciphertext")
	}
	ephemeralPublic, err := ecdh.X25519().NewPublicKey(enc)
	if err != nil {
		return nil, errors.New("invalid HPKE encapsulated key")
	}
	dh, err := privateKey.ECDH(ephemeralPublic)
	if err != nil {
		return nil, errors.New("HPKE key agreement failed")
	}
	defer zeroCredentialBytes(dh)
	kemSuite := hpkeKEMSuiteID()
	eaePRK := hpkeLabeledExtract(kemSuite, nil, "eae_prk", dh)
	defer zeroCredentialBytes(eaePRK)
	kemContext := append(append([]byte{}, enc...), privateKey.PublicKey().Bytes()...)
	sharedSecret, err := hpkeLabeledExpand(kemSuite, eaePRK, "shared_secret", kemContext, 32)
	if err != nil {
		return nil, errors.New("HPKE key schedule failed")
	}
	defer zeroCredentialBytes(sharedSecret)
	key, nonce, err := hpkeKeySchedule(sharedSecret, []byte(hpkeInfo))
	if err != nil {
		return nil, errors.New("HPKE key schedule failed")
	}
	defer zeroCredentialBytes(key)
	aad, err := credentialAAD(req, envelope.KeyID)
	if err != nil {
		return nil, errors.New("credential context encoding failed")
	}
	block, err := aes.NewCipher(key)
	if err != nil {
		return nil, errors.New("HPKE cipher initialization failed")
	}
	aead, err := cipher.NewGCM(block)
	if err != nil {
		return nil, errors.New("HPKE cipher initialization failed")
	}
	plaintext, err := aead.Open(nil, nonce, ciphertext, aad)
	if err != nil {
		return nil, errors.New("credential envelope authentication failed")
	}
	return plaintext, nil
}

 
func (s *server) decryptCredentialRequest(req request) ([]byte, error) {
	privateKey, ok := s.credentialPrivateKeys[req.CredentialKeyID]
	if !ok {
		return nil, errors.New("credential encryption key is not pinned")
	}
	return openCredentialEnvelope(privateKey, req, credentialEnvelope{
		KeyID: req.CredentialKeyID,
		Enc: req.CredentialEnc,
		Ciphertext: req.CredentialCiphertext,
	})
}
