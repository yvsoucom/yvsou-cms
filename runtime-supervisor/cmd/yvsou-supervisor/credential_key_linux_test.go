// SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

//go:build linux

package main

import (
	"os"
	"path/filepath"
	"testing"
)

func TestLoadCredentialPrivateKeyRejectsInvalidKeyIDBeforeFileAccess(t *testing.T) {
	if _, err := loadCredentialPrivateKey("/does/not/exist", "../escape"); err == nil {
		t.Fatal("expected invalid key ID to be rejected")
	}
}

func TestLoadCredentialPrivateKeyRejectsRelativePath(t *testing.T) {
	if _, err := loadCredentialPrivateKey("credential-key", "credential-2026"); err == nil {
		t.Fatal("expected relative path to be rejected")
	}
}

func TestLoadCredentialPrivateKeyRequiresRootOwnedProtectedDirectory(t *testing.T) {
	if os.Geteuid() != 0 {
		t.Skip("ownership validation test requires root")
	}
	dir := t.TempDir()
	if err := os.Chmod(dir, 0700); err != nil {
		t.Fatal(err)
	}
	path := filepath.Join(dir, "x25519-private-key")
	if err := os.WriteFile(path, make([]byte, 32), 0600); err != nil {
		t.Fatal(err)
	}
	key, err := loadCredentialPrivateKey(path, "credential-2026")
	if err != nil {
		t.Fatalf("expected valid protected X25519 key: %v", err)
	}
	if len(key.PublicKey().Bytes()) != 32 {
		t.Fatal("unexpected X25519 public key length")
	}
	if err := os.Chmod(path, 0644); err != nil {
		t.Fatal(err)
	}
	if _, err := loadCredentialPrivateKey(path, "credential-2026"); err == nil {
		t.Fatal("expected group/world-readable key to be rejected")
	}
}

func TestLoadCredentialPrivateKeyRejectsSymlink(t *testing.T) {
	if os.Geteuid() != 0 {
		t.Skip("ownership validation test requires root")
	}
	dir := t.TempDir()
	if err := os.Chmod(dir, 0700); err != nil {
		t.Fatal(err)
	}
	target := filepath.Join(dir, "target")
	if err := os.WriteFile(target, make([]byte, 32), 0600); err != nil {
		t.Fatal(err)
	}
	link := filepath.Join(dir, "link")
	if err := os.Symlink(target, link); err != nil {
		t.Fatal(err)
	}
	if _, err := loadCredentialPrivateKey(link, "credential-2026"); err == nil {
		t.Fatal("expected symlink to be rejected")
	}
}

 
func TestLoadCredentialPrivateKeyRingSupportsOverlappingKeys(t *testing.T) {
	if os.Geteuid() != 0 {
		t.Skip("ownership validation test requires root")
	}
	dir := t.TempDir()
	if err := os.Chmod(dir, 0700); err != nil {
		t.Fatal(err)
	}
	first := filepath.Join(dir, "first-key")
	second := filepath.Join(dir, "second-key")
	if err := os.WriteFile(first, make([]byte, 32), 0600); err != nil {
		t.Fatal(err)
	}
	rawSecond := make([]byte, 32)
	rawSecond[0] = 7
	if err := os.WriteFile(second, rawSecond, 0600); err != nil {
		t.Fatal(err)
	}
	keys, err := loadCredentialPrivateKeyRing(first+","+second, "credential-old,credential-new")
	if err != nil {
		t.Fatalf("expected overlapping keys to load: %v", err)
	}
	if len(keys) != 2 || keys["credential-old"] == nil || keys["credential-new"] == nil {
		t.Fatal("expected both credential key IDs to be available")
	}
	if _, err := loadCredentialPrivateKeyRing(first+","+second, "duplicate,duplicate"); err == nil {
		t.Fatal("expected duplicate key IDs to be rejected")
	}
	if _, err := loadCredentialPrivateKeyRing(first, ""); err == nil {
		t.Fatal("expected mismatched path and ID counts to be rejected")
	}
}
