// SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

//go:build linux

package main

import (
	"os"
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
