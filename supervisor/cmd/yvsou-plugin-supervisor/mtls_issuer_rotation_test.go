// SPDX-FileCopyrightText: 2024-2026 Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

//go:build linux

package main

import (
	"bytes"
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
	activeSerial, previousSerial, previousUntil := set.status()
	if activeSerial != newCert.SerialNumber.Text(16) || previousSerial != oldCert.SerialNumber.Text(16) ||
		!previousUntil.Equal(now.Add(overlap)) {
		t.Fatal("rotation status does not reflect active and previous issuer")
	}

	now = now.Add(overlap + time.Second)
	if got := len(set.roots().Subjects()); got != 1 {
		t.Fatalf("expired overlap retained %d roots, want 1", got)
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
