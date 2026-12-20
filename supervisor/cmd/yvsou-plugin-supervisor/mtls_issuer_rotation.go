// SPDX-FileCopyrightText: 2024-2026 Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

//go:build linux

package main

import (
	"crypto"
	"crypto/x509"
	"encoding/pem"
	"errors"
	"sync"
	"time"
)

const maximumIssuerOverlap = 30 * 24 * time.Hour

type issuerIdentity struct {
	certificate *x509.Certificate
	signer      crypto.Signer
}

// issuerTrustSet keeps the active signing issuer and, during rotation, the
// previous trust anchor for a bounded overlap. It is deliberately in-memory;
// durable rotation state and distribution are separate required work.
type issuerTrustSet struct {
	mu            sync.RWMutex
	trustDomain   string
	active        issuerIdentity
	previous      *issuerIdentity
	previousUntil time.Time
	now           func() time.Time
}

func newIssuerTrustSet(trustDomain string, certificate *x509.Certificate, signer crypto.Signer) (*issuerTrustSet, error) {
	if err := validateIssuerIdentity(trustDomain, certificate, signer, time.Now()); err != nil {
		return nil, err
	}
	return &issuerTrustSet{
		trustDomain: trustDomain,
		active:      issuerIdentity{certificate: certificate, signer: signer},
		now:         time.Now,
	}, nil
}

func validateIssuerIdentity(trustDomain string, certificate *x509.Certificate, signer crypto.Signer, now time.Time) error {
	if !validTrustDomain(trustDomain) {
		return errors.New("SPIFFE trust domain is invalid")
	}
	if certificate == nil || signer == nil || !certificate.IsCA || !certificate.BasicConstraintsValid ||
		certificate.KeyUsage&x509.KeyUsageCertSign == 0 || certificate.KeyUsage&x509.KeyUsageCRLSign == 0 {
		return errors.New("trusted issuer must be a valid CA with certificate and CRL signing usage")
	}
	if !publicKeysEqual(certificate.PublicKey, signer.Public()) {
		return errors.New("issuer signing key does not match its certificate")
	}
	if len(certificate.URIs) != 1 || certificate.URIs[0].String() != "spiffe://"+trustDomain {
		return errors.New("issuer belongs to a different SPIFFE trust domain")
	}
	if now.Before(certificate.NotBefore) || !now.Before(certificate.NotAfter) {
		return errors.New("trusted issuer is not currently valid")
	}
	return nil
}

// rotate changes the signing issuer while retaining the old trust anchor for
// overlap. Callers must distribute Roots() before relying on certificates
// issued by the new active issuer.
func (s *issuerTrustSet) rotate(certificate *x509.Certificate, signer crypto.Signer, overlap time.Duration) error {
	if overlap <= 0 || overlap > maximumIssuerOverlap {
		return errors.New("issuer overlap is outside the permitted range")
	}
	s.mu.Lock()
	defer s.mu.Unlock()
	now := s.now()
	if err := validateIssuerIdentity(s.trustDomain, certificate, signer, now); err != nil {
		return err
	}
	if publicKeysEqual(s.active.certificate.PublicKey, certificate.PublicKey) ||
		s.active.certificate.SerialNumber.Cmp(certificate.SerialNumber) == 0 {
		return errors.New("replacement issuer must have a distinct key and serial")
	}
	next := issuerIdentity{certificate: certificate, signer: signer}
	previous := s.active
	s.active = next
	s.previous = &previous
	s.previousUntil = now.Add(overlap)
	return nil
}

func (s *issuerTrustSet) activeIssuer() (*x509.Certificate, crypto.Signer) {
	s.mu.RLock()
	defer s.mu.RUnlock()
	return s.active.certificate, s.active.signer
}

// roots returns a fresh pool containing the active issuer and, while the
// overlap remains valid, the previous issuer.
func (s *issuerTrustSet) roots() *x509.CertPool {
	s.mu.RLock()
	defer s.mu.RUnlock()
	roots := x509.NewCertPool()
	roots.AddCert(s.active.certificate)
	if s.previous != nil && s.now().Before(s.previousUntil) {
		roots.AddCert(s.previous.certificate)
	}
	return roots
}

// trustBundlePEM returns the active trust anchor and, during the overlap,
// the previous trust anchor as a PEM bundle suitable for an authenticated
// distribution channel. It contains public certificates only.
func (s *issuerTrustSet) trustBundlePEM() ([]byte, error) {
	s.mu.RLock()
	defer s.mu.RUnlock()
	if s.active.certificate == nil {
		return nil, errors.New("active issuer certificate is unavailable")
	}
	var bundle []byte
	bundle = pem.EncodeToMemory(&pem.Block{Type: "CERTIFICATE", Bytes: s.active.certificate.Raw})
	if s.previous != nil && s.now().Before(s.previousUntil) {
		if s.previous.certificate == nil {
			return nil, errors.New("previous issuer certificate is unavailable")
		}
		bundle = append(bundle, pem.EncodeToMemory(&pem.Block{Type: "CERTIFICATE", Bytes: s.previous.certificate.Raw})...)
	}
	return bundle, nil
}

func (s *issuerTrustSet) retirePrevious() bool {
	s.mu.Lock()
	defer s.mu.Unlock()
	if s.previous == nil {
		return false
	}
	if s.now().Before(s.previousUntil) {
		return false
	}
	s.previous = nil
	s.previousUntil = time.Time{}
	return true
}

func (s *issuerTrustSet) status() (activeSerial string, previousSerial string, previousUntil time.Time) {
	s.mu.RLock()
	defer s.mu.RUnlock()
	activeSerial = s.active.certificate.SerialNumber.Text(16)
	if s.previous != nil && s.now().Before(s.previousUntil) {
		previousSerial = s.previous.certificate.SerialNumber.Text(16)
		previousUntil = s.previousUntil
	}
	return activeSerial, previousSerial, previousUntil
}
