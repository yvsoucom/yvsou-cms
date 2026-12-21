// SPDX-FileCopyrightText: 2024-2026 Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

//go:build linux

package main

import (
	"bytes"
	"crypto/x509"
	"encoding/pem"
	"os"
	"path/filepath"
	"testing"
	"time"
)

func TestIssuerRotationRetainsPreviousTrustAnchorDuringOverlap(t *testing.T) {
	now := time.Now().UTC().Truncate(time.Second)
	oldCert, oldSigner, err := loadOrCreateTrustedIssuer(filepath.Join(t.TempDir(), "old"), "yvsou.test", uint32(os.Geteuid()), now)
	if err != nil {
		t.Fatal(err)
	}
	newCert, newSigner, err := loadOrCreateTrustedIssuer(filepath.Join(t.TempDir(), "new"), "yvsou.test", uint32(os.Geteuid()), now)
	if err != nil {
		t.Fatal(err)
	}
	set, err := newIssuerTrustSet("yvsou.test", oldCert, oldSigner)
	if err != nil {
		t.Fatal(err)
	}
	set.now = func() time.Time { return now }
	const overlap = 2 * time.Hour
	if err := set.rotate(newCert, newSigner, overlap); err != nil {
		t.Fatal(err)
	}
	active, signer := set.activeIssuer()
	if active.SerialNumber.Cmp(newCert.SerialNumber) != 0 || !publicKeysEqual(active.PublicKey, signer.Public()) {
		t.Fatal("replacement issuer did not become active")
	}
	subjects := set.roots().Subjects()
	if len(subjects) != 2 || !containsSubject(subjects, oldCert.RawSubject) || !containsSubject(subjects, newCert.RawSubject) {
		t.Fatalf("overlap roots do not contain both issuers: got %d roots", len(subjects))
	}
	bundle, err := set.trustBundlePEM()
	if err != nil {
		t.Fatal(err)
	}
	bundleSerials := parseBundleSerials(t, bundle)
	if len(bundleSerials) != 2 || bundleSerials[0] != newCert.SerialNumber.Text(16) || bundleSerials[1] != oldCert.SerialNumber.Text(16) {
		t.Fatalf("overlap trust bundle has unexpected issuer serials: %v", bundleSerials)
	}
	activeSerial, previousSerial, previousUntil := set.status()
	if activeSerial != newCert.SerialNumber.Text(16) || previousSerial != oldCert.SerialNumber.Text(16) ||
		!previousUntil.Equal(now.Add(overlap)) {
		t.Fatal("rotation status does not reflect active and previous issuer")
	}

	now = now.Add(overlap + time.Second)
	if got := len(set.roots().Subjects()); got != 1 {
		t.Fatalf("expired overlap retained %d roots, want 1", got)
	}
	bundle, err = set.trustBundlePEM()
	if err != nil {
		t.Fatal(err)
	}
	bundleSerials = parseBundleSerials(t, bundle)
	if len(bundleSerials) != 1 || bundleSerials[0] != newCert.SerialNumber.Text(16) {
		t.Fatalf("expired trust bundle retained an old issuer: %v", bundleSerials)
	}
	if !set.retirePrevious() {
		t.Fatal("expired previous issuer was not retired")
	}
	if set.retirePrevious() {
		t.Fatal("previous issuer was retired more than once")
	}
}

func TestIssuerRotationRejectsInvalidReplacementAndOverlap(t *testing.T) {
	now := time.Now()
	oldCert, oldSigner, err := loadOrCreateTrustedIssuer(filepath.Join(t.TempDir(), "old"), "yvsou.test", uint32(os.Geteuid()), now)
	if err != nil {
		t.Fatal(err)
	}
	newCert, newSigner, err := loadOrCreateTrustedIssuer(filepath.Join(t.TempDir(), "new"), "other.test", uint32(os.Geteuid()), now)
	if err != nil {
		t.Fatal(err)
	}
	set, err := newIssuerTrustSet("yvsou.test", oldCert, oldSigner)
	if err != nil {
		t.Fatal(err)
	}
	for _, overlap := range []time.Duration{0, -time.Second, maximumIssuerOverlap + time.Second} {
		if err := set.rotate(oldCert, oldSigner, overlap); err == nil {
			t.Errorf("invalid overlap %s was accepted", overlap)
		}
	}
	if err := set.rotate(newCert, newSigner, time.Hour); err == nil {
		t.Fatal("issuer from a different trust domain was accepted")
	}
	if active, _ := set.activeIssuer(); active.SerialNumber.Cmp(oldCert.SerialNumber) != 0 {
		t.Fatal("failed rotation changed the active issuer")
	}
}

func containsSubject(subjects [][]byte, want []byte) bool {
	for _, subject := range subjects {
		if bytes.Equal(subject, want) {
			return true
		}
	}
	return false
}

func parseBundleSerials(t *testing.T, bundle []byte) []string {
	t.Helper()
	var serials []string
	for len(bundle) > 0 {
		block, rest := pem.Decode(bundle)
		if block == nil || block.Type != "CERTIFICATE" {
			t.Fatal("trust bundle contains invalid PEM data")
		}
		cert, err := x509.ParseCertificate(block.Bytes)
		if err != nil {
			t.Fatalf("parse trust bundle certificate: %v", err)
		}
		serials = append(serials, cert.SerialNumber.Text(16))
		bundle = rest
	}
	return serials
}
