// SPDX-FileCopyrightText: 2024-2026 Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

//go:build linux

package main

import (
	"os"
	"path/filepath"
	"strconv"
	"testing"
	"time"
)

func TestDurableRevocationStorePersistsAndReloads(t *testing.T) {
	dir := filepath.Join(t.TempDir(), "pki")
	now := time.Now().UTC().Truncate(time.Nanosecond)
	store, err := loadDurableRevocationStore(dir, uint32(os.Geteuid()), now)
	if err != nil {
		t.Fatal(err)
	}
	if store.isRevoked("a1") {
		t.Fatal("new store unexpectedly revoked a serial")
	}
	if err := store.revoke("a1", now); err != nil {
		t.Fatal(err)
	}
	if !store.isRevoked("a1") {
		t.Fatal("revoked serial was not denied in memory")
	}
	reloaded, err := loadDurableRevocationStore(dir, uint32(os.Geteuid()), now.Add(time.Second))
	if err != nil {
		t.Fatal(err)
	}
	if !reloaded.isRevoked("a1") {
		t.Fatal("revoked serial was not retained across reload")
	}
	if err := reloaded.revoke("a1", now.Add(time.Second)); err != nil {
		t.Fatal(err)
	}
}

func TestDurableRevocationStoreRejectsMalformedState(t *testing.T) {
	now := time.Now().UTC()
	cases := []string{
		"wrong-header\n",
		revocationStoreHeader,
		revocationStoreHeader + "\na1\t0\n",
		revocationStoreHeader + "\na1\tnot-a-time\n",
		revocationStoreHeader + "\nA1\t1\n",
		revocationStoreHeader + "\na1\t1\na1\t2\n",
		revocationStoreHeader + "\na2\t1\na1\t2\n",
		revocationStoreHeader + "\na1\t" + strconv.FormatInt(now.Add(time.Hour).UnixNano(), 10) + "\n",
	}
	for _, data := range cases {
		if _, err := parseRevocationEntries([]byte(data), now); err == nil {
			t.Errorf("malformed revocation state was accepted: %q", data)
		}
	}
}

func TestDurableRevocationStoreRejectsSymlinkAndInsecureFile(t *testing.T) {
	base := t.TempDir()
	dir := filepath.Join(base, "pki")
	if err := os.Mkdir(dir, 0700); err != nil {
		t.Fatal(err)
	}
	target := filepath.Join(base, "target")
	if err := os.WriteFile(target, []byte(revocationStoreHeader+"\n"), 0600); err != nil {
		t.Fatal(err)
	}
	if err := os.Symlink(target, filepath.Join(dir, revocationStoreFile)); err != nil {
		t.Fatal(err)
	}
	if _, err := loadDurableRevocationStore(dir, uint32(os.Geteuid()), time.Now()); err == nil {
		t.Fatal("symlink revocation store was accepted")
	}

	if err := os.Remove(filepath.Join(dir, revocationStoreFile)); err != nil {
		t.Fatal(err)
	}
	if err := os.WriteFile(filepath.Join(dir, revocationStoreFile), []byte(revocationStoreHeader+"\n"), 0644); err != nil {
		t.Fatal(err)
	}
	if _, err := loadDurableRevocationStore(dir, uint32(os.Geteuid()), time.Now()); err == nil {
		t.Fatal("world-readable revocation store was accepted")
	}
}

func TestDurableRevocationStoreRejectsInvalidSerials(t *testing.T) {
	dir := filepath.Join(t.TempDir(), "pki")
	store, err := loadDurableRevocationStore(dir, uint32(os.Geteuid()), time.Now())
	if err != nil {
		t.Fatal(err)
	}
	for _, serial := range []string{"", "0", "00", "A1", "aG", "a1/2", "8000000000000000000000000000000000000000"} {
		if err := store.revoke(serial, time.Now()); err == nil {
			t.Errorf("invalid serial %q was accepted", serial)
		}
		if !store.isRevoked(serial) {
			t.Errorf("invalid serial %q was not rejected by fail-closed lookup", serial)
		}
	}
}
