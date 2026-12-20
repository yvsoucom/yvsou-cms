// SPDX-FileCopyrightText: 2024-2026 Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

//go:build linux

package main

import (
	"bytes"
	"crypto"
	"crypto/x509"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"os"
	"path/filepath"
	"time"
)

const (
	issuerRotationStateFile = "issuer-rotation.json"
	maximumIssuerStateSize  = 64 * 1024
)

type issuerRotationSnapshot struct {
	Version       int    `json:"version"`
	TrustDomain   string `json:"trust_domain"`
	ActiveCert    []byte `json:"active_cert"`
	ActiveKey     []byte `json:"active_key"`
	PreviousCert  []byte `json:"previous_cert,omitempty"`
	PreviousUntil int64  `json:"previous_until,omitempty"`
}

// durableIssuerRotationStore persists the complete signing/trust snapshot in
// one atomic file. It is a storage primitive; callers must coordinate loading
// and saving it with issuer issuance and authenticated trust-bundle delivery.
type durableIssuerRotationStore struct {
	path        string
	expectedUID uint32
}

func loadDurableIssuerRotationStore(directory string, expectedUID uint32) (*durableIssuerRotationStore, error) {
	if directory == "" || !filepath.IsAbs(directory) || filepath.Clean(directory) != directory {
		return nil, errors.New("issuer rotation directory must be an absolute, clean path")
	}
	if err := ensurePrivateIssuerDirectory(directory, expectedUID); err != nil {
		return nil, err
	}
	return &durableIssuerRotationStore{
		path: filepath.Join(directory, issuerRotationStateFile), expectedUID: expectedUID,
	}, nil
}

// save snapshots the active issuer key and any still-valid previous trust
// anchor. The private key never leaves the protected state file.
func (s *durableIssuerRotationStore) save(set *issuerTrustSet) error {
	if set == nil {
		return errors.New("issuer trust set is required")
	}
	set.mu.RLock()
	defer set.mu.RUnlock()
	now := set.now()
	if err := validateIssuerIdentity(set.trustDomain, set.active.certificate, set.active.signer, now); err != nil {
		return fmt.Errorf("validate active issuer before persistence: %w", err)
	}
	activeKey, err := x509.MarshalPKCS8PrivateKey(set.active.signer)
	if err != nil {
		return fmt.Errorf("encode active issuer key: %w", err)
	}
	snapshot := issuerRotationSnapshot{
		Version: 1, TrustDomain: set.trustDomain,
		ActiveCert: set.active.certificate.Raw, ActiveKey: activeKey,
	}
	if set.previous != nil && now.Before(set.previousUntil) {
		if err := validateIssuerCertificate(set.trustDomain, set.previous.certificate, now); err != nil {
			return fmt.Errorf("validate previous issuer before persistence: %w", err)
		}
		if set.previousUntil.After(set.previous.certificate.NotAfter) {
			return errors.New("issuer overlap exceeds the previous certificate validity")
		}
		snapshot.PreviousCert = set.previous.certificate.Raw
		snapshot.PreviousUntil = set.previousUntil.UnixNano()
	}
	data, err := json.Marshal(snapshot)
	if err != nil {
		return fmt.Errorf("encode issuer rotation state: %w", err)
	}
	if len(data) == 0 || len(data) > maximumIssuerStateSize {
		return errors.New("issuer rotation state exceeds the maximum size")
	}
	return writeIssuerRotationSnapshot(s.path, data)
}

// load reconstructs the trust set from one validated snapshot. An expired
// previous issuer is discarded; malformed or partially populated state fails.
// rotate persists the complete replacement trust snapshot before publishing it
// in memory. A failed write leaves the currently active issuer unchanged.
// A second rotation is rejected while an earlier overlap is still active so
// no peer loses a trust anchor before its advertised deadline.
func (s *durableIssuerRotationStore) rotate(set *issuerTrustSet, certificate *x509.Certificate, signer crypto.Signer, overlap time.Duration) error {
	if set == nil {
		return errors.New("issuer trust set is required")
	}
	if overlap <= 0 || overlap > maximumIssuerOverlap {
		return errors.New("issuer overlap is outside the permitted range")
	}
	set.mu.Lock()
	defer set.mu.Unlock()
	now := set.now()
	if set.previous != nil && now.Before(set.previousUntil) {
		return errors.New("an issuer overlap is already active")
	}
	if err := validateIssuerIdentity(set.trustDomain, certificate, signer, now); err != nil {
		return err
	}
	if publicKeysEqual(set.active.certificate.PublicKey, certificate.PublicKey) ||
		set.active.certificate.SerialNumber.Cmp(certificate.SerialNumber) == 0 {
		return errors.New("replacement issuer must have a distinct key and serial")
	}
	until := now.Add(overlap)
	if until.After(set.active.certificate.NotAfter) {
		return errors.New("issuer overlap exceeds the active issuer validity")
	}
	candidate := &issuerTrustSet{
		trustDomain:   set.trustDomain,
		active:        issuerIdentity{certificate: certificate, signer: signer},
		previous:      &issuerIdentity{certificate: set.active.certificate, signer: set.active.signer},
		previousUntil: until,
		now:           set.now,
	}
	if err := s.save(candidate); err != nil {
		return fmt.Errorf("persist replacement issuer before activation: %w", err)
	}
	set.active = candidate.active
	set.previous = candidate.previous
	set.previousUntil = candidate.previousUntil
	return nil
}

func (s *durableIssuerRotationStore) load(trustDomain string, now time.Time) (*issuerTrustSet, error) {
	data, err := readRevocationFile(s.path, s.expectedUID)
	if err != nil {
		return nil, fmt.Errorf("read issuer rotation state: %w", err)
	}
	if len(data) == 0 || len(data) > maximumIssuerStateSize {
		return nil, errors.New("issuer rotation state has an invalid size")
	}
	var snapshot issuerRotationSnapshot
	decoder := json.NewDecoder(bytes.NewReader(data))
	decoder.DisallowUnknownFields()
	if err := decoder.Decode(&snapshot); err != nil {
		return nil, fmt.Errorf("decode issuer rotation state: %w", err)
	}
	if err := decoder.Decode(new(any)); err != io.EOF {
		return nil, errors.New("issuer rotation state contains trailing JSON")
	}
	if snapshot.Version != 1 || snapshot.TrustDomain != trustDomain || !validTrustDomain(snapshot.TrustDomain) ||
		len(snapshot.ActiveCert) == 0 || len(snapshot.ActiveKey) == 0 {
		return nil, errors.New("issuer rotation state metadata is invalid")
	}
	activeCert, err := x509.ParseCertificate(snapshot.ActiveCert)
	if err != nil {
		return nil, fmt.Errorf("parse active issuer certificate: %w", err)
	}
	parsedKey, err := x509.ParsePKCS8PrivateKey(snapshot.ActiveKey)
	if err != nil {
		return nil, fmt.Errorf("parse active issuer private key: %w", err)
	}
	activeSigner, ok := parsedKey.(crypto.Signer)
	if !ok {
		return nil, errors.New("active issuer private key is not a signing key")
	}
	if err := validateIssuerIdentity(trustDomain, activeCert, activeSigner, now); err != nil {
		return nil, fmt.Errorf("validate active issuer: %w", err)
	}
	set, err := newIssuerTrustSet(trustDomain, activeCert, activeSigner)
	if err != nil {
		return nil, err
	}
	set.now = func() time.Time { return now }
	if len(snapshot.PreviousCert) == 0 {
		if snapshot.PreviousUntil != 0 {
			return nil, errors.New("issuer rotation overlap deadline has no previous certificate")
		}
		return set, nil
	}
	if snapshot.PreviousUntil <= 0 {
		return nil, errors.New("previous issuer overlap deadline is invalid")
	}
	previousCert, err := x509.ParseCertificate(snapshot.PreviousCert)
	if err != nil {
		return nil, fmt.Errorf("parse previous issuer certificate: %w", err)
	}
	if !validIssuerCertificateForDomain(trustDomain, previousCert) {
		return nil, errors.New("previous issuer certificate is invalid or belongs to a different trust domain")
	}
	until := time.Unix(0, snapshot.PreviousUntil)
	if until.After(now.Add(maximumIssuerOverlap)) || until.After(previousCert.NotAfter) {
		return nil, errors.New("previous issuer overlap deadline is outside the permitted range")
	}
	if previousCert.SerialNumber.Cmp(activeCert.SerialNumber) == 0 ||
		publicKeysEqual(previousCert.PublicKey, activeCert.PublicKey) {
		return nil, errors.New("active and previous issuer identities must be distinct")
	}
	if now.Before(until) {
		if err := validateIssuerCertificate(trustDomain, previousCert, now); err != nil {
			return nil, fmt.Errorf("validate previous issuer: %w", err)
		}
		set.previous = &issuerIdentity{certificate: previousCert}
		set.previousUntil = until
	}
	return set, nil
}

func validIssuerCertificateForDomain(trustDomain string, certificate *x509.Certificate) bool {
	return validTrustDomain(trustDomain) && certificate != nil && certificate.IsCA &&
		certificate.BasicConstraintsValid &&
		certificate.KeyUsage&x509.KeyUsageCertSign != 0 &&
		certificate.KeyUsage&x509.KeyUsageCRLSign != 0 &&
		len(certificate.URIs) == 1 && certificate.URIs[0].String() == "spiffe://"+trustDomain
}

func validateIssuerCertificate(trustDomain string, certificate *x509.Certificate, now time.Time) error {
	if !validIssuerCertificateForDomain(trustDomain, certificate) {
		return errors.New("issuer certificate is invalid or belongs to a different trust domain")
	}
	if now.Before(certificate.NotBefore) || !now.Before(certificate.NotAfter) {
		return errors.New("issuer certificate is not currently valid")
	}
	return nil
}

func writeIssuerRotationSnapshot(path string, data []byte) error {
	dir := filepath.Dir(path)
	file, err := os.CreateTemp(dir, ".issuer-rotation-*")
	if err != nil {
		return err
	}
	tempPath := file.Name()
	defer os.Remove(tempPath)
	if err := file.Chmod(0600); err != nil {
		_ = file.Close()
		return err
	}
	if _, err := file.Write(data); err != nil {
		_ = file.Close()
		return err
	}
	if err := file.Sync(); err != nil {
		_ = file.Close()
		return err
	}
	if err := file.Close(); err != nil {
		return err
	}
	if err := os.Rename(tempPath, path); err != nil {
		return err
	}
	dirFile, err := os.Open(dir)
	if err != nil {
		return err
	}
	defer dirFile.Close()
	return dirFile.Sync()
}
