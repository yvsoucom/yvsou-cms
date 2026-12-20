// SPDX-FileCopyrightText: 2024-2026 Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

//go:build linux

package main

import (
	"os"
	"path/filepath"
	"testing"
	"time"
)

func TestDurableIssuerRotationStoreRestoresOverlap(t *testing.T) {
	now := time.Now().UTC().Truncate(time.Second)
	uid := uint32(os.Geteuid())
	oldCert, oldSigner, err := loadOrCreateTrustedIssuer(filepath.Join(t.TempDir(), "old"), "yvsou.test", uid, now)
	if err != nil {
		t.Fatal(err)
	}
	newCert, newSigner, err := loadOrCreateTrustedIssuer(filepath.Join(t.TempDir(), "new"), "yvsou.test", uid, now)
	if err != nil {
		t.Fatal(err)
	}
	set, err := newIssuerTrustSet("yvsou.test", oldCert, oldSigner)
	if err != nil {
		t.Fatal(err)
	}
	set.now = func() time.Time { return now }
	const overlap = 3 * time.Hour
	if err := set.rotate(newCert, newSigner, overlap); err != nil {
		t.Fatal(err)
	}

	directory := filepath.Join(t.TempDir(), "state")
	store, err := loadDurableIssuerRotationStore(directory, uid)
	if err != nil {
		t.Fatal(err)
	}
	if err := store.save(set); err != nil {
		t.Fatal(err)
	}
	info, err := os.Stat(store.path)
	if err != nil {
		t.Fatal(err)
	}
	if info.Mode().Perm() != 0600 {
		t.Fatalf("rotation state mode = %o, want 0600", info.Mode().Perm())
	}

	restored, err := store.load("yvsou.test", now)
	if err != nil {
		t.Fatal(err)
	}
	active, signer := restored.activeIssuer()
	if active.SerialNumber.Cmp(newCert.SerialNumber) != 0 || !publicKeysEqual(active.PublicKey, signer.Public()) {
		t.Fatal("restored active issuer does not match persisted issuer")
	}
	roots := restored.roots().Subjects()
	if len(roots) != 2 || !containsSubject(roots, oldCert.RawSubject) || !containsSubject(roots, newCert.RawSubject) {
		t.Fatalf("restored overlap roots are incomplete: got %d", len(roots))
	}
	_, previousSerial, previousUntil := restored.status()
	if previousSerial != oldCert.SerialNumber.Text(16) || !previousUntil.Equal(now.Add(overlap)) {
		t.Fatal("restored previous issuer or overlap deadline is incorrect")
	}
}

func TestDurableIssuerRotationStoreDropsExpiredPreviousIssuer(t *testing.T) {
	now := time.Now().UTC().Truncate(time.Second)
	uid := uint32(os.Geteuid())
	oldCert, oldSigner, err := loadOrCreateTrustedIssuer(filepath.Join(t.TempDir(), "old"), "yvsou.test", uid, now)
	if err != nil {
		t.Fatal(err)
	}
	newCert, newSigner, err := loadOrCreateTrustedIssuer(filepath.Join(t.TempDir(), "new"), "yvsou.test", uid, now)
	if err != nil {
		t.Fatal(err)
	}
	set, err := newIssuerTrustSet("yvsou.test", oldCert, oldSigner)
	if err != nil {
		t.Fatal(err)
	}
	set.now = func() time.Time { return now }
	if err := set.rotate(newCert, newSigner, time.Hour); err != nil {
		t.Fatal(err)
	}
	store, err := loadDurableIssuerRotationStore(filepath.Join(t.TempDir(), "state"), uid)
	if err != nil {
		t.Fatal(err)
	}
	now = now.Add(time.Hour + time.Second)
	if err := store.save(set); err != nil {
		t.Fatal(err)
	}
	restored, err := store.load("yvsou.test", now)
	if err != nil {
		t.Fatal(err)
	}
	if got := len(restored.roots().Subjects()); got != 1 {
		t.Fatalf("expired previous issuer retained %d roots, want 1", got)
	}
}

func TestDurableIssuerRotationStoreRejectsCorruptState(t *testing.T) {
	uid := uint32(os.Geteuid())
	store, err := loadDurableIssuerRotationStore(filepath.Join(t.TempDir(), "state"), uid)
	if err != nil {
		t.Fatal(err)
	}
	if err := os.WriteFile(store.path, []byte(`{"version":1,"unexpected":true}`), 0600); err != nil {
		t.Fatal(err)
	}
	if _, err := store.load("yvsou.test", time.Now()); err == nil {
		t.Fatal("unknown snapshot fields were accepted")
	}
}
