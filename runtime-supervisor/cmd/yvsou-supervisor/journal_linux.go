// SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

//go:build linux

package main

import (
	"bytes"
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

const maxJournalRecords = 10000

type journalRecord struct {
	PluginID string `json:"plugin_id"`
	PackageDigest string `json:"package_digest"`
	ManifestDigest string `json:"manifest_digest,omitempty"`
	CredentialVersion int64 `json:"credential_version,omitempty"`
	CredentialDigest string `json:"credential_digest,omitempty"`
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
	CredentialVersion int64 `json:"credential_version,omitempty"`
	CredentialDigest string `json:"credential_digest,omitempty"`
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
	closed bool
	failed bool
	// syncDir is injectable for deterministic durability-failure tests.
	syncDir func() error
	state journalState
}

func openOperationJournal(dir string) (*operationJournal, error) {
	if !filepath.IsAbs(dir) || filepath.Clean(dir) != dir { return nil, errors.New("invalid journal directory") }
	info, err := os.Lstat(dir)
	resolved, resolveErr := filepath.EvalSymlinks(dir)
	if resolveErr != nil || resolved != dir { return nil, errors.New("journal directory must not traverse symlinks") }
	if err != nil || !info.IsDir() || info.Mode()&os.ModeSymlink != 0 { return nil, errors.New("unsafe journal directory") }
	st, ok := info.Sys().(*syscall.Stat_t)
	if !ok || st.Uid != 0 || info.Mode().Perm()&0077 != 0 { return nil, errors.New("journal directory must be root-owned and private") }
	lock, err := os.OpenFile(filepath.Join(dir, "journal.lock"), os.O_CREATE|os.O_RDWR|syscall.O_NOFOLLOW, 0600)
	if err != nil { return nil, errors.New("cannot open journal lock") }
	li, err := lock.Stat()
	if err != nil || !li.Mode().IsRegular() || li.Mode().Perm() != 0600 { lock.Close(); return nil, errors.New("unsafe journal lock") }
	lst, ok := li.Sys().(*syscall.Stat_t)
	if !ok || lst.Uid != 0 || lst.Nlink != 1 { lock.Close(); return nil, errors.New("invalid journal lock ownership") }
	if err := syscall.Flock(int(lock.Fd()), syscall.LOCK_EX|syscall.LOCK_NB); err != nil { lock.Close(); return nil, errors.New("journal already has a writer") }
	// A crash may leave the exclusive temporary file behind. The committed
	// journal.json is authoritative; discard only a private, root-owned regular
	// orphan while holding the writer lock. Never follow or unlink an unsafe path.
	if err := removeStaleJournalTemp(dir); err != nil { _ = lock.Close(); return nil, err }
	j := &operationJournal{dir:dir, path:filepath.Join(dir,"journal.json"), lock:lock}
	f, err := os.OpenFile(j.path, os.O_RDONLY|syscall.O_NOFOLLOW, 0)
	if err == nil {
		defer f.Close()
		fi, e := f.Stat()
		if e != nil || !fi.Mode().IsRegular() || fi.Mode().Perm() != 0600 || fi.Size() > 16*1024*1024 { j.Close(); return nil, errors.New("unsafe journal file") }
		fs, ok := fi.Sys().(*syscall.Stat_t)
		if !ok || fs.Uid != 0 || fs.Nlink != 1 { j.Close(); return nil, errors.New("invalid journal file ownership") }
		raw, readErr := io.ReadAll(io.LimitReader(f, 16*1024*1024+1))
		if readErr != nil || len(raw) > 16*1024*1024 {
			j.Close()
			return nil, errors.New("cannot safely read journal")
		}
		if err := rejectDuplicateKeys(raw); err != nil {
			j.Close()
			return nil, errors.New("journal contains duplicate or malformed JSON keys")
		}
		dec := json.NewDecoder(bytes.NewReader(raw))
		dec.DisallowUnknownFields()
		if err := dec.Decode(&j.state); err != nil { j.Close(); return nil, errors.New("cannot decode journal") }
		if dec.Decode(new(any)) != io.EOF || j.state.Version != 1 || j.state.Plugins == nil || j.state.Records == nil || validateJournalState(j.state) != nil { j.Close(); return nil, errors.New("invalid journal state") }
	} else if os.IsNotExist(err) {
		j.state = journalState{Version:1, Plugins:map[string]journalPluginState{}, Records:map[string]journalRecord{}}
		if err := j.persist(); err != nil { j.Close(); return nil, err }
	} else { j.Close(); return nil, errors.New("cannot open journal") }
	return j,nil
}

// validateJournalState rejects records that could otherwise be replayed as a
// terminal response or used to establish a generation after restart.
func validateJournalState(state journalState) error {
	if state.Version != 1 || state.Plugins == nil || state.Records == nil || len(state.Records) > maxJournalRecords {
		return errors.New("invalid journal state envelope")
	}
	for plugin, current := range state.Plugins {
		if !pluginID.MatchString(plugin) || current.Generation < 0 || current.Generation > maxSafeInteger ||
			!digest.MatchString(current.PackageDigest) || !digest.MatchString(current.ManifestDigest) ||
			current.CredentialVersion < 0 || current.CredentialVersion > maxSafeInteger {
			return errors.New("invalid journal plugin state")
		}
		if current.CredentialVersion == 0 && current.CredentialDigest != "" {
			return errors.New("credential digest without a credential version")
		}
		if current.CredentialVersion > 0 && !digest.MatchString(current.CredentialDigest) {
			return errors.New("invalid journal credential digest")
		}
	}
	terminal := map[string]bool{
		"in_progress": true, "rejected": true, "conflict": true,
		"stale_generation": true, "unavailable": true, "internal_error": true,
	}
	for key, record := range state.Records {
		if !uuidV4.MatchString(key) || record.IdempotencyKey != key ||
			!pluginID.MatchString(record.PluginID) || record.Generation < 0 || record.Generation > maxSafeInteger ||
			!digest.MatchString(record.PackageDigest) || !digest.MatchString(record.SemanticDigest) ||
			record.Result != "" || !terminal[record.Status] {
			return errors.New("invalid journal operation record")
		}
		if _, err := time.Parse(time.RFC3339, record.UpdatedAt); err != nil {
			return errors.New("invalid journal operation timestamp")
		}
		switch record.Operation {
		case "provision":
			if !digest.MatchString(record.ManifestDigest) || record.CredentialVersion != 0 || record.CredentialDigest != "" {
				return errors.New("invalid provision journal record")
			}
		case "deliver_database_credential":
			if record.CredentialVersion < 1 || record.CredentialVersion > maxSafeInteger || !digest.MatchString(record.CredentialDigest) || record.ManifestDigest != "" {
				return errors.New("invalid credential journal record")
			}
		case "verify":
			if record.CredentialVersion < 1 || record.CredentialVersion > maxSafeInteger || record.ManifestDigest != "" || record.CredentialDigest != "" {
				return errors.New("invalid verification journal record")
			}
		case "stop", "remove_code":
			if record.ManifestDigest != "" || record.CredentialVersion != 0 || record.CredentialDigest != "" {
				return errors.New("invalid lifecycle journal record")
			}
		default:
			return errors.New("unknown journal operation")
		}
	}
	return nil
}

func removeStaleJournalTemp(dir string) error {
	path := filepath.Join(dir, ".journal.tmp")
	info, err := os.Lstat(path)
	if os.IsNotExist(err) { return nil }
	if err != nil { return errors.New("cannot inspect stale journal temporary file") }
	st, ok := info.Sys().(*syscall.Stat_t)
	if !ok || !info.Mode().IsRegular() || info.Mode().Perm() != 0600 || st.Uid != 0 || st.Nlink != 1 {
		return errors.New("unsafe stale journal temporary file")
	}
	if err := os.Remove(path); err != nil { return errors.New("cannot remove stale journal temporary file") }
	d, err := os.Open(dir)
	if err != nil { return err }
	defer d.Close()
	if err := d.Sync(); err != nil { return err }
	return nil
}

func (j *operationJournal) Close() error {
	if j == nil {
		return nil
	}
	j.mu.Lock()
	defer j.mu.Unlock()
	if j.lock == nil {
		return nil
	}
	j.closed = true
	_ = syscall.Flock(int(j.lock.Fd()), syscall.LOCK_UN)
	err := j.lock.Close()
	j.lock = nil
	return err
}

func (j *operationJournal) persist() (retErr error) {
	defer func() {
		if retErr != nil {
			// Any write failure leaves the durable state uncertain. This instance
			// must stop serving until a fresh process reloads the committed file.
			j.failed = true
		}
	}()
	raw, err := json.Marshal(j.state); if err != nil { return err }
	tmp, err := os.OpenFile(filepath.Join(j.dir,".journal.tmp"), os.O_WRONLY|os.O_CREATE|os.O_EXCL|syscall.O_NOFOLLOW,0600)
	if err != nil { return err }
	clean := true
	defer func(){ _ = tmp.Close(); if clean { _ = os.Remove(tmp.Name()) } }()
	if _,err=tmp.Write(raw); err != nil { return err }
	if err=tmp.Sync(); err != nil { return err }
	if err=tmp.Close(); err != nil { return err }
	if err=os.Rename(tmp.Name(),j.path); err != nil { return err }
	if j.syncDir != nil {
		if err = j.syncDir(); err != nil { return err }
	} else {
		d, openErr := os.Open(j.dir); if openErr != nil { return openErr }; defer d.Close()
		if err = d.Sync(); err != nil { return err }
	}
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
		CredentialKeyID string `json:"credential_key_id,omitempty"`
		CredentialEnc string `json:"credential_enc,omitempty"`
		CredentialCiphertext string `json:"credential_ciphertext,omitempty"`
	}{req.Operation,req.PluginID,req.Generation,req.PackageDigest,req.ManifestDigest,req.CredentialVersion,req.Challenge,req.CredentialKeyID,req.CredentialEnc,req.CredentialCiphertext}
	raw,_:=json.Marshal(semantic); sum:=sha256.Sum256(raw); return hex.EncodeToString(sum[:])
}

// Lookup returns only the durable generation binding; it never claims a
// workload is running or healthy.
func (j *operationJournal) Lookup(pluginID string) (journalPluginState, bool) {
	j.mu.Lock()
	defer j.mu.Unlock()
	if j.closed || j.failed { return journalPluginState{}, false }
	state, ok := j.state.Plugins[pluginID]
	return state, ok
}

// Begin persists an intent before any external side effect. A retry with the
// same key and semantic request returns the existing record; key reuse with a
// different request, stale generations, and generation rebinding are rejected.
func (j *operationJournal) Begin(req request) (journalRecord, bool, error) {
	j.mu.Lock()
	defer j.mu.Unlock()
	if j.closed || j.failed { return journalRecord{}, false, errors.New("journal is unavailable") }
	if req.IdempotencyKey == "" || req.Operation == "inspect" || req.Operation == "health" {
		return journalRecord{}, false, errors.New("journal requires a state-changing request")
	}
	digest := semanticRequestDigest(req)
	if existing, ok := j.state.Records[req.IdempotencyKey]; ok {
		if existing.PluginID != req.PluginID || existing.Operation != req.Operation || existing.SemanticDigest != digest {
			return journalRecord{}, false, errors.New("idempotency conflict")
		}
		return existing, true, nil
	}

	// Never permit two unfinished mutations for one plugin. After a crash, an
	// in_progress intent remains a durable fence until host-state reconciliation
	// can prove its outcome; a later generation must not overtake it.
	for _, pending := range j.state.Records {
		if pending.PluginID == req.PluginID && pending.Status == "in_progress" {
			return journalRecord{}, false, errors.New("plugin has an interrupted or in-progress operation")
		}
	}
	if len(j.state.Records) >= maxJournalRecords {
		return journalRecord{}, false, errors.New("journal capacity reached")
	}
	plugin, exists := j.state.Plugins[req.PluginID]
	switch req.Operation {
	case "provision":
		if exists && req.Generation < plugin.Generation {
			return journalRecord{}, false, errors.New("stale generation")
		}
		if exists && req.Generation == plugin.Generation {
			if req.PackageDigest != plugin.PackageDigest || req.ManifestDigest != plugin.ManifestDigest {
				return journalRecord{}, false, errors.New("generation digest conflict")
			}
			return journalRecord{}, false, errors.New("generation already provisioned")
		}
		if req.ManifestDigest == "" {
			return journalRecord{}, false, errors.New("manifest digest required")
		}
	case "deliver_database_credential", "verify", "stop", "remove_code":
		if !exists || req.Generation != plugin.Generation || req.PackageDigest != plugin.PackageDigest {
			return journalRecord{}, false, errors.New("stale generation or unknown plugin")
		}
		if req.Operation == "deliver_database_credential" {
			if req.CredentialVersion < 1 {
				return journalRecord{}, false, errors.New("invalid credential version")
			}
			sum := sha256.Sum256([]byte(req.CredentialKeyID + "\x00" + req.CredentialEnc + "\x00" + req.CredentialCiphertext))
			credentialDigest := hex.EncodeToString(sum[:])
			if req.CredentialVersion < plugin.CredentialVersion ||
				(req.CredentialVersion == plugin.CredentialVersion && credentialDigest != plugin.CredentialDigest) {
				return journalRecord{}, false, errors.New("credential version conflict")
			}
		}
		if req.Operation == "verify" && req.CredentialVersion != plugin.CredentialVersion {
			return journalRecord{}, false, errors.New("verification credential version mismatch")
		}
	default:
		return journalRecord{}, false, errors.New("unsupported journal operation")
	}

	record := journalRecord{
		PluginID: req.PluginID,
		PackageDigest: req.PackageDigest,
		ManifestDigest: req.ManifestDigest,
		Generation: req.Generation,
		Operation: req.Operation,
		IdempotencyKey: req.IdempotencyKey,
		SemanticDigest: digest,
		CredentialVersion: req.CredentialVersion,
		Status: "in_progress",
		UpdatedAt: time.Now().UTC().Format(time.RFC3339),
	}
	if req.Operation == "deliver_database_credential" {
		sum := sha256.Sum256([]byte(req.CredentialKeyID + "\x00" + req.CredentialEnc + "\x00" + req.CredentialCiphertext))
		record.CredentialDigest = hex.EncodeToString(sum[:])
	}
	j.state.Records[req.IdempotencyKey] = record
	if err := j.persist(); err != nil {
		delete(j.state.Records, req.IdempotencyKey)
		return journalRecord{}, false, err
	}
	return record, false, nil
}

// Complete records only a bounded protocol status; raw diagnostics are never
// persisted in the journal.
func (j *operationJournal) Complete(key, status string) error {
	j.mu.Lock()
	defer j.mu.Unlock()
	if j.closed || j.failed { return errors.New("journal is unavailable") }
	// No operation may be marked successful until a real host driver can
	// supply independently verified completion evidence. The current
	// supervisor is intentionally a protocol scaffold, so "ok" is forbidden.
	allowed := map[string]bool{"rejected": true, "conflict": true, "stale_generation": true, "unavailable": true, "internal_error": true}
	if !allowed[status] {
		return errors.New("invalid or unverified terminal journal status")
	}
	record, ok := j.state.Records[key]
	if !ok || record.Status != "in_progress" {
		return errors.New("journal intent not found or already terminal")
	}

	previousRecord := record
	previousPlugin, hadPlugin := j.state.Plugins[record.PluginID]
	if status == "ok" {
		switch record.Operation {
		case "provision":
			next := journalPluginState{
				Generation: record.Generation,
				PackageDigest: record.PackageDigest,
				ManifestDigest: record.ManifestDigest,
			}
			if hadPlugin && previousPlugin.Generation == record.Generation {
				next.CredentialVersion = previousPlugin.CredentialVersion
				next.CredentialDigest = previousPlugin.CredentialDigest
			}
			j.state.Plugins[record.PluginID] = next
		case "deliver_database_credential":
			if !hadPlugin || previousPlugin.Generation != record.Generation ||
				record.CredentialVersion < previousPlugin.CredentialVersion ||
				(record.CredentialVersion == previousPlugin.CredentialVersion && record.CredentialDigest != previousPlugin.CredentialDigest) {
				return errors.New("credential state changed before acknowledgement")
			}
			previousPlugin.CredentialVersion = record.CredentialVersion
			previousPlugin.CredentialDigest = record.CredentialDigest
			j.state.Plugins[record.PluginID] = previousPlugin
		case "remove_code":
			delete(j.state.Plugins, record.PluginID)
		}
	}

	record.Status = status
	record.UpdatedAt = time.Now().UTC().Format(time.RFC3339)
	j.state.Records[key] = record
	if err := j.persist(); err != nil {
		j.state.Records[key] = previousRecord
		if hadPlugin {
			j.state.Plugins[record.PluginID] = previousPlugin
		} else {
			delete(j.state.Plugins, record.PluginID)
		}
		return err
	}
	return nil
}
