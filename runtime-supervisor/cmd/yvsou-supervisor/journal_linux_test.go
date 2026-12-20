// SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

//go:build linux

package main

import (
	"errors"
	"bytes"
	"os"
	"path/filepath"
	"testing"
)

func journalRequest(op, key string, generation int64) request {
	return request{Protocol:1,RequestID:"123e4567-e89b-42d3-a456-426614174000",IdempotencyKey:key,Operation:op,PluginID:"EduPlugin",Generation:generation,PackageDigest:"aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa",ManifestDigest:"bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb"}
}

func TestJournalPersistsIntentAndReturnsExactRetry(t *testing.T) {
	if os.Geteuid()!=0 { t.Skip("journal ownership tests require root") }
	dir:=t.TempDir()
	j,err:=openOperationJournal(dir); if err!=nil { t.Fatal(err) }
	req:=journalRequest("provision","123e4567-e89b-42d3-a456-426614174001",1)
	first,retry,err:=j.Begin(req); if err!=nil || retry || first.Status!="in_progress" { t.Fatalf("unexpected begin: %#v %v %v",first,retry,err) }
	req.RequestID="123e4567-e89b-42d3-a456-426614174002"
	second,retry,err:=j.Begin(req); if err!=nil || !retry || second.SemanticDigest!=first.SemanticDigest { t.Fatalf("retry not idempotent: %#v %v %v",second,retry,err) }
	if err:=j.Close(); err!=nil { t.Fatal(err) }
	j,err=openOperationJournal(dir); if err!=nil { t.Fatal(err) }; defer j.Close()
	third,retry,err:=j.Begin(req); if err!=nil || !retry || third.Status!="in_progress" { t.Fatalf("intent not durable: %#v %v %v",third,retry,err) }
}

func TestJournalRejectsKeyReuseAndStaleGeneration(t *testing.T) {
	if os.Geteuid()!=0 { t.Skip("journal ownership tests require root") }
	j,err:=openOperationJournal(t.TempDir()); if err!=nil { t.Fatal(err) }; defer j.Close()
	req:=journalRequest("provision","123e4567-e89b-42d3-a456-426614174003",4)
	if _,_,err:=j.Begin(req); err!=nil { t.Fatal(err) }
	changed:=req; changed.PackageDigest="cccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccc"
	if _,_,err:=j.Begin(changed); err==nil { t.Fatal("expected idempotency conflict") }
	stale:=journalRequest("stop","123e4567-e89b-42d3-a456-426614174004",3)
	if _,_,err:=j.Begin(stale); err==nil { t.Fatal("expected stale generation rejection") }
}

func TestJournalRequiresProvisionBeforeStopAndRejectsSecondWriter(t *testing.T) {
	if os.Geteuid()!=0 { t.Skip("journal ownership tests require root") }
	dir:=t.TempDir()
	j,err:=openOperationJournal(dir); if err!=nil { t.Fatal(err) }
	if _,err:=openOperationJournal(dir); err==nil { t.Fatal("expected exclusive writer lock") }
	stop:=journalRequest("stop","123e4567-e89b-42d3-a456-426614174005",1)
	if _,_,err:=j.Begin(stop); err==nil { t.Fatal("expected stop without provision to fail") }
	_ = j.Close()
}

func TestJournalCompletesOnlyKnownIntentAndStatus(t *testing.T) {
	if os.Geteuid()!=0 { t.Skip("journal ownership tests require root") }
	j,err:=openOperationJournal(t.TempDir()); if err!=nil { t.Fatal(err) }; defer j.Close()
	req:=journalRequest("provision","123e4567-e89b-42d3-a456-426614174006",1)
	if _,_,err:=j.Begin(req); err!=nil { t.Fatal(err) }
	if err:=j.Complete(req.IdempotencyKey,"ok"); err!=nil { t.Fatal(err) }
	if err:=j.Complete(req.IdempotencyKey,"ok"); err==nil { t.Fatal("expected duplicate completion to fail") }
	if err:=j.Complete(req.IdempotencyKey,"secret-bearing-diagnostic"); err==nil { t.Fatal("expected arbitrary status to fail") }
}

// Test concurrent duplicate requests against the same journal instance. Exactly
// one caller creates the intent; all others observe the same durable record.
func TestJournalConcurrentBeginIsSerialized(t *testing.T) {
	if os.Geteuid() != 0 {
		t.Skip("journal ownership tests require root")
	}
	j, err := openOperationJournal(t.TempDir())
	if err != nil {
		t.Fatal(err)
	}
	defer j.Close()

	req := journalRequest("provision", "123e4567-e89b-42d3-a456-426614174099", 1)
	const callers = 24
	type outcome struct {
		retry bool
		err error
		record journalRecord
	}
	results := make(chan outcome, callers)
	for i := 0; i < callers; i++ {
		go func() {
			record, retry, err := j.Begin(req)
			results <- outcome{retry: retry, err: err, record: record}
		}()
	}
	created := 0
	for i := 0; i < callers; i++ {
		got := <-results
		if got.err != nil {
			t.Fatalf("concurrent Begin failed: %v", got.err)
		}
		if got.record.Status != "in_progress" || got.record.SemanticDigest != semanticRequestDigest(req) {
			t.Fatalf("unexpected concurrent journal record: %#v", got.record)
		}
		if !got.retry {
			created++
		}
	}
	if created != 1 {
		t.Fatalf("expected exactly one new intent, got %d", created)
	}
}

func TestJournalCommitsCredentialVersionOnlyAfterAcknowledgedSuccess(t *testing.T) {
	if os.Geteuid() != 0 {
		t.Skip("journal ownership tests require root")
	}
	j, err := openOperationJournal(t.TempDir())
	if err != nil {
		t.Fatal(err)
	}
	defer j.Close()

	provision := journalRequest("provision", "123e4567-e89b-42d3-a456-426614174100", 2)
	if _, _, err := j.Begin(provision); err != nil {
		t.Fatal(err)
	}
	if state, exists := j.Lookup(provision.PluginID); exists {
		t.Fatal("in-progress provision must not establish a generation")
	}
	if err := j.Complete(provision.IdempotencyKey, "ok"); err != nil {
		t.Fatal(err)
	}
	if state, exists := j.Lookup(provision.PluginID); !exists || state.Generation != 2 {
		t.Fatalf("successful provision did not commit generation: %#v %v", state, exists)
	}

	delivery := request{
		Protocol: 1,
		RequestID: "123e4567-e89b-42d3-a456-426614174101",
		IdempotencyKey: "123e4567-e89b-42d3-a456-426614174102",
		Operation: "deliver_database_credential",
		PluginID: provision.PluginID,
		Generation: 2,
		PackageDigest: provision.PackageDigest,
		CredentialVersion: 7,
		CredentialKeyID: "credential-2026",
		CredentialEnc: "ephemeral-public-key",
		CredentialCiphertext: "encrypted-payload",
	}
	if _, _, err := j.Begin(delivery); err != nil {
		t.Fatal(err)
	}
	if state, _ := j.Lookup(provision.PluginID); state.CredentialVersion != 0 {
		t.Fatal("in-progress delivery must not advance credential version")
	}
	if err := j.Complete(delivery.IdempotencyKey, "ok"); err != nil {
		t.Fatal(err)
	}
	state, _ := j.Lookup(provision.PluginID)
	if state.CredentialVersion != 7 || state.CredentialDigest == "" {
		t.Fatalf("successful delivery did not commit credential version: %#v", state)
	}

	conflict := delivery
	conflict.RequestID = "123e4567-e89b-42d3-a456-426614174103"
	conflict.IdempotencyKey = "123e4567-e89b-42d3-a456-426614174104"
	conflict.CredentialCiphertext = "different-ciphertext"
	if _, _, err := j.Begin(conflict); err == nil {
		t.Fatal("same credential version with different ciphertext must conflict")
	}
}

func TestJournalRejectsOperationsAfterClose(t *testing.T) {
	if os.Geteuid() != 0 {
		t.Skip("journal ownership tests require root")
	}
	j, err := openOperationJournal(t.TempDir())
	if err != nil {
		t.Fatal(err)
	}
	if err := j.Close(); err != nil {
		t.Fatal(err)
	}
	req := journalRequest("provision", "123e4567-e89b-42d3-a456-426614174150", 1)
	if _, _, err := j.Begin(req); err == nil {
		t.Fatal("closed journal accepted a new intent")
	}
	if err := j.Complete(req.IdempotencyKey, "unavailable"); err == nil {
		t.Fatal("closed journal accepted completion")
	}
	if _, exists := j.Lookup(req.PluginID); exists {
		t.Fatal("closed journal returned state")
	}
}

func TestJournalRecoversSafeOrphanedTemporaryFile(t *testing.T) {
	if os.Geteuid() != 0 { t.Skip("journal ownership tests require root") }
	dir := t.TempDir()
	if err := os.WriteFile(filepath.Join(dir, ".journal.tmp"), []byte("partial crash write"), 0600); err != nil { t.Fatal(err) }
	j, err := openOperationJournal(dir)
	if err != nil { t.Fatalf("safe orphan should be discarded: %v", err) }
	defer j.Close()
	if _, err := os.Lstat(filepath.Join(dir, ".journal.tmp")); !os.IsNotExist(err) { t.Fatalf("orphan temp remains: %v", err) }
	if _, exists := j.Lookup("EduPlugin"); exists { t.Fatal("orphan temp must never be treated as committed journal state") }
}

func TestJournalRejectsUnsafeOrphanedTemporaryFile(t *testing.T) {
	if os.Geteuid() != 0 { t.Skip("journal ownership tests require root") }
	dir := t.TempDir()
	target := filepath.Join(dir, "target")
	if err := os.WriteFile(target, []byte("do not unlink target"), 0600); err != nil { t.Fatal(err) }
	if err := os.Symlink(target, filepath.Join(dir, ".journal.tmp")); err != nil { t.Fatal(err) }
	if _, err := openOperationJournal(dir); err == nil { t.Fatal("symlinked orphan temp must fail closed") }
	if raw, err := os.ReadFile(target); err != nil || string(raw) != "do not unlink target" { t.Fatal("unsafe temp cleanup affected target") }
}

func TestJournalFencesPluginAfterInterruptedOperationAcrossRestart(t *testing.T) {
	if os.Geteuid() != 0 { t.Skip("journal ownership tests require root") }
	dir := t.TempDir()
	j, err := openOperationJournal(dir)
	if err != nil { t.Fatal(err) }
	first := journalRequest("provision", "123e4567-e89b-42d3-a456-426614174201", 1)
	if _, retry, err := j.Begin(first); err != nil || retry { t.Fatalf("begin failed: retry=%v err=%v", retry, err) }
	if err := j.Close(); err != nil { t.Fatal(err) }

	j, err = openOperationJournal(dir)
	if err != nil { t.Fatal(err) }
	defer j.Close()
	stop := journalRequest("stop", "123e4567-e89b-42d3-a456-426614174202", 1)
	if _, _, err := j.Begin(stop); err == nil { t.Fatal("stop overtook interrupted provision") }
	next := journalRequest("provision", "123e4567-e89b-42d3-a456-426614174203", 2)
	if _, _, err := j.Begin(next); err == nil { t.Fatal("new generation overtook interrupted provision") }

	// An exact retry remains observable but is never treated as completed work.
	got, retry, err := j.Begin(first)
	if err != nil || !retry || got.Status != "in_progress" { t.Fatalf("interrupted intent retry mismatch: %#v retry=%v err=%v", got, retry, err) }
}

func TestJournalRejectsGroupOrWorldAccessibleDirectory(t *testing.T) {
	if os.Geteuid() != 0 { t.Skip("journal ownership tests require root") }
	for _, mode := range []os.FileMode{0750, 0700 | 0004, 0777} {
		dir := t.TempDir()
		if err := os.Chmod(dir, mode); err != nil { t.Fatal(err) }
		if _, err := openOperationJournal(dir); err == nil { t.Fatalf("journal accepted directory mode %04o", mode) }
	}
}

func TestJournalRejectsUnknownPersistedTerminalStatusAfterRestart(t *testing.T) {
	if os.Geteuid() != 0 {
		t.Skip("journal ownership tests require root")
	}
	dir := t.TempDir()
	j, err := openOperationJournal(dir)
	if err != nil {
		t.Fatal(err)
	}
	req := journalRequest("provision", "123e4567-e89b-42d3-a456-426614174210", 1)
	if _, _, err := j.Begin(req); err != nil {
		t.Fatal(err)
	}
	if err := j.Close(); err != nil {
		t.Fatal(err)
	}

	path := filepath.Join(dir, "journal.json")
	raw, err := os.ReadFile(path)
	if err != nil {
		t.Fatal(err)
	}
	const valid = `"status":"in_progress"`
	if !bytes.Contains(raw, []byte(valid)) {
		t.Fatal("expected persisted in-progress record")
	}
	raw = bytes.Replace(raw, []byte(valid), []byte(`"status":"success-ish"`), 1)
	if err := os.WriteFile(path, raw, 0600); err != nil {
		t.Fatal(err)
	}
	if _, err := openOperationJournal(dir); err == nil {
		t.Fatal("journal accepted an unknown persisted status")
	}
}

func TestJournalFailsClosedAfterPostRenameDirectorySyncFailure(t *testing.T) {
	if os.Geteuid() != 0 {
		t.Skip("journal ownership tests require root")
	}
	dir := t.TempDir()
	j, err := openOperationJournal(dir)
	if err != nil {
		t.Fatal(err)
	}
	j.syncDir = func() error {
		return errors.New("injected directory fsync failure")
	}
	req := journalRequest("provision", "123e4567-e89b-42d3-a456-426614174211", 1)
	if _, _, err := j.Begin(req); err == nil {
		t.Fatal("expected persistence failure")
	}
	if _, exists := j.Lookup(req.PluginID); exists {
		t.Fatal("poisoned journal exposed possibly divergent in-memory state")
	}
	next := journalRequest("provision", "123e4567-e89b-42d3-a456-426614174212", 2)
	if _, _, err := j.Begin(next); err == nil {
		t.Fatal("poisoned journal accepted another mutation")
	}
	if err := j.Close(); err != nil {
		t.Fatal(err)
	}

	// Rename completed before the injected directory-sync error, so after
	// restart the durable intent is loaded and fences this plugin.
	recovered, err := openOperationJournal(dir)
	if err != nil {
		t.Fatal(err)
	}
	defer recovered.Close()
	if _, _, err := recovered.Begin(next); err == nil {
		t.Fatal("restarted journal allowed a newer generation to overtake intent")
	}
	retry, isRetry, err := recovered.Begin(req)
	if err != nil || !isRetry || retry.Status != "in_progress" {
		t.Fatalf("committed intent was not recovered as an unfinished fence: %#v retry=%v err=%v", retry, isRetry, err)
	}
}

func TestJournalRejectsPersistedResultPayloadAfterRestart(t *testing.T) {
	if os.Geteuid() != 0 {
		t.Skip("journal ownership tests require root")
	}
	dir := t.TempDir()
	j, err := openOperationJournal(dir)
	if err != nil {
		t.Fatal(err)
	}
	req := journalRequest("provision", "123e4567-e89b-42d3-a456-426614174220", 1)
	if _, _, err := j.Begin(req); err != nil {
		t.Fatal(err)
	}
	if err := j.Close(); err != nil {
		t.Fatal(err)
	}

	path := filepath.Join(dir, "journal.json")
	raw, err := os.ReadFile(path)
	if err != nil {
		t.Fatal(err)
	}
	const valid = `"status":"in_progress"`
	if !bytes.Contains(raw, []byte(valid)) {
		t.Fatal("expected persisted in-progress record")
	}
	raw = bytes.Replace(raw, []byte(valid), []byte(`"status":"in_progress","result":"unexpected"`), 1)
	if err := os.WriteFile(path, raw, 0600); err != nil {
		t.Fatal(err)
	}
	if _, err := openOperationJournal(dir); err == nil {
		t.Fatal("journal accepted an unexpected persisted result payload")
	}
}
