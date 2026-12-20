// SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

//go:build linux

package main

import (
	"crypto/sha256"
	"encoding/hex"
	"encoding/json"
	"errors"
	"io"
	"os"
	"path/filepath"
	"sync"
	"syscall"
	"time"
)

type journalRecord struct {
	PluginID string `json:"plugin_id"`
	Generation int64 `json:"generation"`
	Operation string `json:"operation"`
	IdempotencyKey string `json:"idempotency_key"`
	SemanticDigest string `json:"semantic_digest"`
	Status string `json:"status"`
	Result string `json:"result,omitempty"`
	UpdatedAt string `json:"updated_at"`
}

type journalPluginState struct {
	Generation int64 `json:"generation"`
	PackageDigest string `json:"package_digest"`
	ManifestDigest string `json:"manifest_digest,omitempty"`
}

type journalState struct {
	Version int `json:"version"`
	Plugins map[string]journalPluginState `json:"plugins"`
	Records map[string]journalRecord `json:"records"`
}

type operationJournal struct {
	mu sync.Mutex
	dir string
	path string
	lock *os.File
	state journalState
}

func openOperationJournal(dir string) (*operationJournal, error) {
	if !filepath.IsAbs(dir) || filepath.Clean(dir) != dir { return nil, errors.New("invalid journal directory") }
	info, err := os.Lstat(dir)
	resolved, resolveErr := filepath.EvalSymlinks(dir)
	if resolveErr != nil || resolved != dir { return nil, errors.New("journal directory must not traverse symlinks") }
	if err != nil || !info.IsDir() || info.Mode()&os.ModeSymlink != 0 { return nil, errors.New("unsafe journal directory") }
	st, ok := info.Sys().(*syscall.Stat_t)
	if !ok || st.Uid != 0 || info.Mode().Perm()&0022 != 0 { return nil, errors.New("journal directory must be root-owned and private") }
	lock, err := os.OpenFile(filepath.Join(dir, "journal.lock"), os.O_CREATE|os.O_RDWR|syscall.O_NOFOLLOW, 0600)
	if err != nil { return nil, errors.New("cannot open journal lock") }
	li, err := lock.Stat()
	if err != nil || !li.Mode().IsRegular() || li.Mode().Perm() != 0600 { lock.Close(); return nil, errors.New("unsafe journal lock") }
	lst, ok := li.Sys().(*syscall.Stat_t)
	if !ok || lst.Uid != 0 || lst.Nlink != 1 { lock.Close(); return nil, errors.New("invalid journal lock ownership") }
	if err := syscall.Flock(int(lock.Fd()), syscall.LOCK_EX|syscall.LOCK_NB); err != nil { lock.Close(); return nil, errors.New("journal already has a writer") }
	j := &operationJournal{dir:dir, path:filepath.Join(dir,"journal.json"), lock:lock}
	f, err := os.OpenFile(j.path, os.O_RDONLY|syscall.O_NOFOLLOW, 0)
	if err == nil {
		defer f.Close()
		fi, e := f.Stat()
		if e != nil || !fi.Mode().IsRegular() || fi.Mode().Perm() != 0600 || fi.Size() > 16*1024*1024 { j.Close(); return nil, errors.New("unsafe journal file") }
		fs, ok := fi.Sys().(*syscall.Stat_t)
		if !ok || fs.Uid != 0 || fs.Nlink != 1 { j.Close(); return nil, errors.New("invalid journal file ownership") }
		dec := json.NewDecoder(f); dec.DisallowUnknownFields()
		if err := dec.Decode(&j.state); err != nil { j.Close(); return nil, errors.New("cannot decode journal") }
		if dec.Decode(new(any)) != io.EOF || j.state.Version != 1 || j.state.Plugins == nil || j.state.Records == nil { j.Close(); return nil, errors.New("invalid journal state") }
	} else if os.IsNotExist(err) {
		j.state = journalState{Version:1, Plugins:map[string]journalPluginState{}, Records:map[string]journalRecord{}}
		if err := j.persist(); err != nil { j.Close(); return nil, err }
	} else { j.Close(); return nil, errors.New("cannot open journal") }
	return j,nil
}

func (j *operationJournal) Close() error {
	if j == nil || j.lock == nil { return nil }
	_ = syscall.Flock(int(j.lock.Fd()), syscall.LOCK_UN)
	err := j.lock.Close(); j.lock=nil; return err
}

func (j *operationJournal) persist() error {
	raw, err := json.Marshal(j.state); if err != nil { return err }
	tmp, err := os.OpenFile(filepath.Join(j.dir,".journal.tmp"), os.O_WRONLY|os.O_CREATE|os.O_EXCL|syscall.O_NOFOLLOW,0600)
	if err != nil { return err }
	clean := true
	defer func(){ _ = tmp.Close(); if clean { _ = os.Remove(tmp.Name()) } }()
	if _,err=tmp.Write(raw); err != nil { return err }
	if err=tmp.Sync(); err != nil { return err }
	if err=tmp.Close(); err != nil { return err }
	if err=os.Rename(tmp.Name(),j.path); err != nil { return err }
	d,err:=os.Open(j.dir); if err != nil { return err }; defer d.Close()
	if err=d.Sync(); err != nil { return err }
	clean=false
	return nil
}

func semanticRequestDigest(req request) string {
	semantic := struct {
		Operation string `json:"operation"`
		PluginID string `json:"plugin_id"`
		Generation int64 `json:"generation"`
		PackageDigest string `json:"package_digest"`
		ManifestDigest string `json:"manifest_digest,omitempty"`
		CredentialVersion int64 `json:"credential_version,omitempty"`
		Challenge string `json:"challenge,omitempty"`
	}{req.Operation,req.PluginID,req.Generation,req.PackageDigest,req.ManifestDigest,req.CredentialVersion,req.Challenge}
	raw,_:=json.Marshal(semantic); sum:=sha256.Sum256(raw); return hex.EncodeToString(sum[:])
}

// Begin persists an intent before any external side effect. A retry with the
// same key and semantic request returns the existing record; key reuse with a
// different request, stale generations, and generation rebinding are rejected.
func (j *operationJournal) Begin(req request) (journalRecord, bool, error) {
	j.mu.Lock()
	defer j.mu.Unlock()
	if req.IdempotencyKey == "" || req.Operation == "inspect" || req.Operation == "health" { return journalRecord{},false,errors.New("journal requires a state-changing request") }
	digest:=semanticRequestDigest(req)
	if existing,ok:=j.state.Records[req.IdempotencyKey]; ok {
		if existing.PluginID!=req.PluginID || existing.Operation!=req.Operation || existing.SemanticDigest!=digest { return journalRecord{},false,errors.New("idempotency conflict") }
		return existing,true,nil
	}
	plugin,exists:=j.state.Plugins[req.PluginID]
	if exists && req.Generation < plugin.Generation { return journalRecord{},false,errors.New("stale generation") }
	if exists && req.Generation == plugin.Generation && (req.PackageDigest!=plugin.PackageDigest || (req.ManifestDigest!="" && req.ManifestDigest!=plugin.ManifestDigest)) { return journalRecord{},false,errors.New("generation digest conflict") }
	if exists && req.Generation > plugin.Generation && req.Operation!="provision" { return journalRecord{},false,errors.New("new generation requires provision") }
	if !exists && req.Operation!="provision" { return journalRecord{},false,errors.New("plugin generation is not provisioned") }
	if req.Operation=="provision" { j.state.Plugins[req.PluginID]=journalPluginState{Generation:req.Generation,PackageDigest:req.PackageDigest,ManifestDigest:req.ManifestDigest} }
	rec:=journalRecord{PluginID:req.PluginID,Generation:req.Generation,Operation:req.Operation,IdempotencyKey:req.IdempotencyKey,SemanticDigest:digest,Status:"in_progress",UpdatedAt:time.Now().UTC().Format(time.RFC3339)}
	j.state.Records[req.IdempotencyKey]=rec
	if err:=j.persist(); err!=nil { delete(j.state.Records,req.IdempotencyKey); if !exists { delete(j.state.Plugins,req.PluginID) } else { j.state.Plugins[req.PluginID]=plugin }; return journalRecord{},false,err }
	return rec,false,nil
}

// Complete records only a bounded protocol status; raw diagnostics are never
// persisted in the journal.
func (j *operationJournal) Complete(key,status string) error {
	j.mu.Lock()
	defer j.mu.Unlock()
	allowed:=map[string]bool{"ok":true,"rejected":true,"conflict":true,"stale_generation":true,"unavailable":true,"internal_error":true}
	if !allowed[status] { return errors.New("invalid terminal journal status") }
	rec,ok:=j.state.Records[key]; if !ok || rec.Status!="in_progress" { return errors.New("journal intent not found or already terminal") }
	previous:=rec
	rec.Status=status; rec.UpdatedAt=time.Now().UTC().Format(time.RFC3339); j.state.Records[key]=rec
	if err:=j.persist(); err!=nil { j.state.Records[key]=previous; return err }
	return nil
}
