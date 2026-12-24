// SPDX-FileCopyrightText: 2026 Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

//go:build linux

package main

import (
	"os"
	"path/filepath"
	"strings"
	"testing"
)

func newTestSecretStore(t *testing.T) (*fileSecretStore, string, string) {
	t.Helper()
	dir := t.TempDir()
	state := filepath.Join(dir, "secrets.enc")
	key := filepath.Join(dir, "master.key")
	store, err := newFileSecretStore(state, key)
	if err != nil {
		t.Fatalf("create secret store: %v", err)
	}
	return store, state, key
}

func TestFileSecretStoreEncryptsAndSurvivesRestart(t *testing.T) {
	store, state, key := newTestSecretStore(t)
	secret := strings.Repeat("S", 43)
	record := supervisorSecret{
		InstanceID: "inst-edu-001", Plugin: "eduplugin",
		Endpoint: "https://127.0.0.1:9443", Secret: secret,
	}
	if err := store.Put(record); err != nil {
		t.Fatalf("put credential: %v", err)
	}
	raw, err := os.ReadFile(state)
	if err != nil {
		t.Fatal(err)
	}
	if strings.Contains(string(raw), secret) || strings.Contains(string(raw), record.Endpoint) {
		t.Fatal("secret store persisted plaintext credential material")
	}
	for _, path := range []string{state, key} {
		info, err := os.Stat(path)
		if err != nil {
			t.Fatal(err)
		}
		if info.Mode().Perm() != 0600 {
			t.Fatalf("%s has unsafe mode %o", path, info.Mode().Perm())
		}
	}
	reopened, err := newFileSecretStore(state, key)
	if err != nil {
		t.Fatalf("reopen secret store: %v", err)
	}
	got, ok := reopened.Get(record.InstanceID)
	if !ok || got != record {
		t.Fatalf("recovered credential mismatch: got %+v, ok=%v", got, ok)
	}
}

func TestFileSecretStoreRotationAndRevocationPersist(t *testing.T) {
	store, state, key := newTestSecretStore(t)
	record := supervisorSecret{
		InstanceID: "inst-money-001", Plugin: "moneyplugin",
		Endpoint: "https://127.0.0.1:9444", Secret: strings.Repeat("A", 43),
	}
	if err := store.Put(record); err != nil {
		t.Fatal(err)
	}
	replacement := strings.Repeat("B", 43)
	if err := store.Rotate(record.InstanceID, replacement); err != nil {
		t.Fatal(err)
	}
	rotated, ok := store.Get(record.InstanceID)
	if !ok || rotated.Secret != replacement {
		t.Fatalf("rotation was not applied: %+v", rotated)
	}
	reopened, err := newFileSecretStore(state, key)
	if err != nil {
		t.Fatal(err)
	}
	persisted, ok := reopened.Get(record.InstanceID)
	if !ok || persisted.Secret != replacement {
		t.Fatalf("rotated secret did not survive restart: %+v", persisted)
	}
	if err := reopened.Revoke(record.InstanceID); err != nil {
		t.Fatal(err)
	}
	if _, ok := reopened.Get(record.InstanceID); ok {
		t.Fatal("revoked credential remained retrievable")
	}
	reopened, err = newFileSecretStore(state, key)
	if err != nil {
		t.Fatal(err)
	}
	if _, ok := reopened.Get(record.InstanceID); ok {
		t.Fatal("revocation did not survive restart")
	}
}

func TestFileSecretStoreRejectsDuplicateAndInvalidRecords(t *testing.T) {
	store, _, _ := newTestSecretStore(t)
	record := supervisorSecret{
		InstanceID: "inst-edu-002", Plugin: "eduplugin",
		Endpoint: "https://127.0.0.1:9443", Secret: strings.Repeat("C", 43),
	}
	if err := store.Put(record); err != nil {
		t.Fatal(err)
	}
	if err := store.Put(record); err == nil {
		t.Fatal("duplicate instance credential was accepted")
	}
	record.InstanceID = "bad/instance"
	if err := store.Put(record); err == nil {
		t.Fatal("invalid instance ID was accepted")
	}
	record.InstanceID = "inst-edu-003"
	record.Endpoint = "http://127.0.0.1:9443"
	if err := store.Put(record); err == nil {
		t.Fatal("non-HTTPS endpoint was accepted")
	}
}

func TestFileSecretStoreRejectsTamperedCiphertext(t *testing.T) {
	store, state, key := newTestSecretStore(t)
	record := supervisorSecret{
		InstanceID: "inst-edu-004", Plugin: "eduplugin",
		Endpoint: "https://127.0.0.1:9443", Secret: strings.Repeat("D", 43),
	}
	if err := store.Put(record); err != nil {
		t.Fatal(err)
	}
	data, err := os.ReadFile(state)
	if err != nil {
		t.Fatal(err)
	}
	data[len(data)-3] ^= 1
	if err := os.WriteFile(state, data, 0600); err != nil {
		t.Fatal(err)
	}
	if _, err := newFileSecretStore(state, key); err == nil {
		t.Fatal("tampered ciphertext was accepted")
	}
}

func TestFileSecretStoreRejectsWorldReadableKey(t *testing.T) {
	_, _, key := newTestSecretStore(t)
	if err := os.Chmod(key, 0644); err != nil {
		t.Fatal(err)
	}
	dir := filepath.Dir(key)
	if _, err := newFileSecretStore(filepath.Join(dir, "other.enc"), key); err == nil {
		t.Fatal("world-readable encryption key was accepted")
	}
}
