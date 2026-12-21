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

func TestLoadSupervisorPKICreatesThenRestoresDurableState(t *testing.T) {
	now := time.Now().UTC().Truncate(time.Second)
	directory := filepath.Join(t.TempDir(), "pki")
	uid := uint32(os.Geteuid())

	first, _, revocations, err := loadSupervisorPKI(directory, "yvsou.test", uid, now)
	if err != nil {
		t.Fatal(err)
	}
	if revocations == nil {
		t.Fatal("durable revocation store was not initialized")
	}
	active, _ := first.activeIssuer()
	if active == nil {
		t.Fatal("initial issuer was not initialized")
	}
	if _, err := os.Stat(filepath.Join(directory, issuerRotationStateFile)); err != nil {
		t.Fatalf("initial durable rotation snapshot was not written: %v", err)
	}

	restored, _, _, err := loadSupervisorPKI(directory, "yvsou.test", uid, now.Add(time.Minute))
	if err != nil {
		t.Fatal(err)
	}
	restoredActive, _ := restored.activeIssuer()
	if restoredActive.SerialNumber.Cmp(active.SerialNumber) != 0 {
		t.Fatal("restart did not restore the committed active issuer")
	}
}

func TestLoadSupervisorPKIFailsClosedOnCorruptSnapshot(t *testing.T) {
	now := time.Now().UTC()
	directory := filepath.Join(t.TempDir(), "pki")
	uid := uint32(os.Geteuid())
	store, err := loadDurableIssuerRotationStore(directory, uid)
	if err != nil {
		t.Fatal(err)
	}
	if err := os.WriteFile(store.path, []byte("corrupt"), 0600); err != nil {
		t.Fatal(err)
	}
	if _, _, _, err := loadSupervisorPKI(directory, "yvsou.test", uid, now); err == nil {
		t.Fatal("corrupt committed snapshot was silently replaced")
	}
}

func TestLoadSupervisorPKIRequiresCleanAbsoluteDirectory(t *testing.T) {
	if _, _, _, err := loadSupervisorPKI("relative/pki", "yvsou.test", uint32(os.Geteuid()), time.Now()); err == nil {
		t.Fatal("relative PKI state directory was accepted")
	}
}

func TestLoadSupervisorPKIRestoresRevocationsAcrossRestart(t *testing.T) {
	now := time.Now().UTC().Truncate(time.Second)
	directory := filepath.Join(t.TempDir(), "pki")
	uid := uint32(os.Geteuid())
	_, _, revocations, err := loadSupervisorPKI(directory, "yvsou.test", uid, now)
	if err != nil {
		t.Fatal(err)
	}
	if err := revocations.revoke("a1", now); err != nil {
		t.Fatal(err)
	}

	_, _, restored, err := loadSupervisorPKI(directory, "yvsou.test", uid, now.Add(time.Minute))
	if err != nil {
		t.Fatal(err)
	}
	if !restored.isRevoked("a1") {
		t.Fatal("revocation was not restored during supervisor startup")
	}
}

func TestLoadSupervisorPKIFailsClosedOnCorruptRevocationState(t *testing.T) {
	now := time.Now().UTC()
	directory := filepath.Join(t.TempDir(), "pki")
	uid := uint32(os.Geteuid())
	if _, _, _, err := loadSupervisorPKI(directory, "yvsou.test", uid, now); err != nil {
		t.Fatal(err)
	}
	path := filepath.Join(directory, revocationStoreFile)
	if err := os.WriteFile(path, []byte("corrupt\\n"), 0600); err != nil {
		t.Fatal(err)
	}
	if _, _, _, err := loadSupervisorPKI(directory, "yvsou.test", uid, now.Add(time.Minute)); err == nil {
		t.Fatal("corrupt revocation state was silently replaced during startup")
	}
}
