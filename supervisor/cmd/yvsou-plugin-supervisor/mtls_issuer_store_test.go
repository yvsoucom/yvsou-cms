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

func TestDurableIssuerPersistsAndReloadsSameIdentity(t *testing.T) {
	dir := filepath.Join(t.TempDir(), "pki")
	now := time.Now().UTC().Truncate(time.Second)
	firstCert, firstKey, err := loadOrCreateTrustedIssuer(dir, "yvsou.test", uint32(os.Geteuid()), now)
	if err != nil {
		t.Fatal(err)
	}
	secondCert, secondKey, err := loadOrCreateTrustedIssuer(dir, "yvsou.test", uint32(os.Geteuid()), now.Add(time.Minute))
	if err != nil {
		t.Fatal(err)
	}
	if firstCert.SerialNumber.Cmp(secondCert.SerialNumber) != 0 ||
		!publicKeysEqual(firstKey.Public(), secondKey.Public()) {
		t.Fatal("issuer identity changed across process-style reload")
	}
	for _, name := range []string{issuerCertificateFile, issuerPrivateKeyFile} {
		info, err := os.Stat(filepath.Join(dir, name))
		if err != nil {
			t.Fatal(err)
		}
		if info.Mode().Perm() != 0600 {
			t.Fatalf("%s mode = %o, want 0600", name, info.Mode().Perm())
		}
	}
	info, err := os.Stat(dir)
	if err != nil {
		t.Fatal(err)
	}
	if info.Mode().Perm()&0077 != 0 {
		t.Fatalf("issuer directory permissions are too broad: %o", info.Mode().Perm())
	}
}

func TestDurableIssuerRejectsTrustDomainMismatch(t *testing.T) {
	dir := filepath.Join(t.TempDir(), "pki")
	_, _, err := loadOrCreateTrustedIssuer(dir, "yvsou.test", uint32(os.Geteuid()), time.Now())
	if err != nil {
		t.Fatal(err)
	}
	if _, _, err := loadOrCreateTrustedIssuer(dir, "other.test", uint32(os.Geteuid()), time.Now()); err == nil {
		t.Fatal("issuer for a different trust domain was accepted")
	}
}

func TestDurableIssuerRejectsPartialPair(t *testing.T) {
	dir := filepath.Join(t.TempDir(), "pki")
	if err := os.Mkdir(dir, 0700); err != nil {
		t.Fatal(err)
	}
	if err := os.WriteFile(filepath.Join(dir, issuerPrivateKeyFile), []byte("partial"), 0600); err != nil {
		t.Fatal(err)
	}
	if _, _, err := loadOrCreateTrustedIssuer(dir, "yvsou.test", uint32(os.Geteuid()), time.Now()); err == nil {
		t.Fatal("partial issuer key/certificate pair was accepted")
	}
}

func TestDurableIssuerRejectsInsecureDirectoryAndFile(t *testing.T) {
	base := t.TempDir()
	insecureDir := filepath.Join(base, "insecure")
	if err := os.Mkdir(insecureDir, 0755); err != nil {
		t.Fatal(err)
	}
	if _, _, err := loadOrCreateTrustedIssuer(insecureDir, "yvsou.test", uint32(os.Geteuid()), time.Now()); err == nil {
		t.Fatal("group/world-accessible issuer directory was accepted")
	}

	dir := filepath.Join(base, "pki")
	if _, _, err := loadOrCreateTrustedIssuer(dir, "yvsou.test", uint32(os.Geteuid()), time.Now()); err != nil {
		t.Fatal(err)
	}
	keyPath := filepath.Join(dir, issuerPrivateKeyFile)
	if err := os.Chmod(keyPath, 0644); err != nil {
		t.Fatal(err)
	}
	if _, _, err := loadOrCreateTrustedIssuer(dir, "yvsou.test", uint32(os.Geteuid()), time.Now()); err == nil {
		t.Fatal("group/world-readable issuer key was accepted")
	}
}

func TestDurableIssuerRequiresExactDirectoryMode(t *testing.T) {
	for _, mode := range []os.FileMode{0500, 0701, 0750} {
		dir := filepath.Join(t.TempDir(), "pki")
		if err := os.Mkdir(dir, mode); err != nil {
			t.Fatal(err)
		}
		if _, _, err := loadOrCreateTrustedIssuer(dir, "yvsou.test", uint32(os.Geteuid()), time.Now()); err == nil {
			t.Errorf("issuer directory mode %04o was accepted; want exact 0700", mode)
		}
	}
}

func TestDurableIssuerRejectsSymlinkFiles(t *testing.T) {
	base := t.TempDir()
	dir := filepath.Join(base, "pki")
	if err := os.Mkdir(dir, 0700); err != nil {
		t.Fatal(err)
	}
	target := filepath.Join(base, "target")
	if err := os.WriteFile(target, []byte("not a key"), 0600); err != nil {
		t.Fatal(err)
	}
	if err := os.Symlink(target, filepath.Join(dir, issuerPrivateKeyFile)); err != nil {
		t.Fatal(err)
	}
	if _, _, err := loadOrCreateTrustedIssuer(dir, "yvsou.test", uint32(os.Geteuid()), time.Now()); err == nil {
		t.Fatal("symlink issuer key was accepted")
	}
}

func TestDurableIssuerRejectsInvalidDirectoryAndOwner(t *testing.T) {
	if _, _, err := loadOrCreateTrustedIssuer("relative/pki", "yvsou.test", uint32(os.Geteuid()), time.Now()); err == nil {
		t.Fatal("relative issuer path was accepted")
	}
	dir := filepath.Join(t.TempDir(), "pki")
	if err := os.Mkdir(dir, 0700); err != nil {
		t.Fatal(err)
	}
	if _, _, err := loadOrCreateTrustedIssuer(dir, "yvsou.test", uint32(os.Geteuid()+1), time.Now()); err == nil {
		t.Fatal("directory owned by a different UID was accepted")
	}
}

func TestDurableIssuerRejectsInvalidTrustDomains(t *testing.T) {
	for _, domain := range []string{"", "https://example.test", "user@example.test", "example.test/path", "example.test?x=1"} {
		if _, _, err := loadOrCreateTrustedIssuer(filepath.Join(t.TempDir(), "pki"), domain, uint32(os.Geteuid()), time.Now()); err == nil {
			t.Errorf("invalid trust domain %q was accepted", domain)
		}
	}
}
