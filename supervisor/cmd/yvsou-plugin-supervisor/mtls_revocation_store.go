// SPDX-FileCopyrightText: 2024-2026 Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

//go:build linux

package main

import (
	"crypto/x509"
	"errors"
	"fmt"
	"io"
	"math/big"
	"os"
	"path/filepath"
	"sort"
	"strconv"
	"strings"
	"sync"
	"syscall"
	"time"
)

const (
	revocationStoreFile        = "revoked-serials"
	revocationStoreHeader      = "YVSOU-REVOCATIONS-V1"
	maximumRevocationStoreSize = 1024 * 1024
)

type durableRevocationStore struct {
	mu          sync.RWMutex
	path        string
	expectedUID uint32
	revoked     map[string]time.Time
	unavailable bool
}

// loadDurableRevocationStore loads the protected serial denylist. The caller
// must fail startup if loading or validation fails; an unreadable store must
// never be treated as an empty revocation set.
func loadDurableRevocationStore(directory string, expectedUID uint32, now time.Time) (*durableRevocationStore, error) {
	if directory == "" || !filepath.IsAbs(directory) || filepath.Clean(directory) != directory {
		return nil, errors.New("revocation directory must be an absolute, clean path")
	}
	if err := ensurePrivateIssuerDirectory(directory, expectedUID); err != nil {
		return nil, err
	}
	path := filepath.Join(directory, revocationStoreFile)
	exists, err := secureIssuerFileExists(path, expectedUID)
	if err != nil {
		return nil, err
	}
	store := &durableRevocationStore{path: path, expectedUID: expectedUID, revoked: make(map[string]time.Time)}
	if !exists {
		if err := store.persistLocked(); err != nil {
			return nil, fmt.Errorf("initialize durable revocation store: %w", err)
		}
		return store, nil
	}
	data, err := readRevocationFile(path, expectedUID)
	if err != nil {
		return nil, fmt.Errorf("read durable revocation store: %w", err)
	}
	entries, err := parseRevocationEntries(data, now)
	if err != nil {
		return nil, fmt.Errorf("validate durable revocation store: %w", err)
	}
	store.revoked = entries
	return store, nil
}

// isCertificateRevoked adapts the durable serial denylist to TLS peer
// verification. Missing certificate metadata is rejected rather than treated
// as an unrevoked identity.
func (s *durableRevocationStore) isCertificateRevoked(cert *x509.Certificate) bool {
	if cert == nil || cert.SerialNumber == nil {
		return true
	}
	return s.isRevoked(cert.SerialNumber.Text(16))
}

func (s *durableRevocationStore) isRevoked(serial string) bool {
	s.mu.RLock()
	defer s.mu.RUnlock()
	if s.unavailable || !validCertificateSerial(serial) {
		return true
	}
	_, exists := s.revoked[serial]
	return exists
}

// revoke publishes the deny decision in memory before attempting disk I/O.
// If persistence fails, this process still rejects the certificate and the
// caller must treat the error as a control-plane failure.
func (s *durableRevocationStore) revoke(serial string, now time.Time) error {
	if !validCertificateSerial(serial) {
		return errors.New("certificate serial is invalid")
	}
	s.mu.Lock()
	defer s.mu.Unlock()
	if s.unavailable {
		return errors.New("revocation store is unavailable; supervisor restart is required")
	}
	if _, exists := s.revoked[serial]; exists {
		return nil
	}
	s.revoked[serial] = now.UTC()
	if err := s.persistLocked(); err != nil {
		// Once durable state cannot be committed, no peer can be safely
		// authenticated from this process until the supervisor restarts
		// after storage recovery. The caller must treat this as fatal.
		s.unavailable = true
		return fmt.Errorf("persist certificate revocation: %w", err)
	}
	return nil
}

func (s *durableRevocationStore) persistLocked() error {
	serials := make([]string, 0, len(s.revoked))
	for serial := range s.revoked {
		serials = append(serials, serial)
	}
	sort.Strings(serials)
	var builder strings.Builder
	builder.WriteString(revocationStoreHeader)
	builder.WriteByte('\n')
	for _, serial := range serials {
		builder.WriteString(serial)
		builder.WriteByte('\t')
		builder.WriteString(strconv.FormatInt(s.revoked[serial].UnixNano(), 10))
		builder.WriteByte('\n')
	}
	data := []byte(builder.String())
	if len(data) > maximumRevocationStoreSize {
		return errors.New("revocation store exceeds the maximum size")
	}
	dir := filepath.Dir(s.path)
	file, err := os.CreateTemp(dir, ".revocations-*")
	if err != nil {
		return err
	}
	tempPath := file.Name()
	defer os.Remove(tempPath)
	if err := file.Chmod(0600); err != nil {
		_ = file.Close()
		return err
	}
	if _, err := file.Write(data); err != nil {
		_ = file.Close()
		return err
	}
	if err := file.Sync(); err != nil {
		_ = file.Close()
		return err
	}
	if err := file.Close(); err != nil {
		return err
	}
	if err := os.Rename(tempPath, s.path); err != nil {
		return err
	}
	dirFile, err := os.Open(dir)
	if err != nil {
		return err
	}
	defer dirFile.Close()
	if err := dirFile.Sync(); err != nil {
		return err
	}
	return nil
}

func readRevocationFile(path string, expectedUID uint32) ([]byte, error) {
	fd, err := syscall.Open(path, syscall.O_RDONLY|syscall.O_NOFOLLOW|syscall.O_CLOEXEC, 0)
	if err != nil {
		return nil, err
	}
	file := os.NewFile(uintptr(fd), path)
	defer file.Close()
	info, err := file.Stat()
	if err != nil {
		return nil, err
	}
	if !info.Mode().IsRegular() || info.Mode().Perm() != 0600 || !ownedByUID(info, expectedUID) {
		return nil, errors.New("revocation store must be a regular service-owned file with mode 0600")
	}
	data, err := io.ReadAll(io.LimitReader(file, maximumRevocationStoreSize+1))
	if err != nil {
		return nil, err
	}
	if len(data) == 0 || len(data) > maximumRevocationStoreSize {
		return nil, errors.New("revocation store has an invalid size")
	}
	return data, nil
}

func parseRevocationEntries(data []byte, now time.Time) (map[string]time.Time, error) {
	if len(data) == 0 || len(data) > maximumRevocationStoreSize || data[len(data)-1] != '\n' {
		return nil, errors.New("revocation store framing is invalid")
	}
	lines := strings.Split(string(data), "\n")
	if len(lines) < 2 || lines[0] != revocationStoreHeader || lines[len(lines)-1] != "" {
		return nil, errors.New("revocation store header or framing is invalid")
	}
	entries := make(map[string]time.Time, len(lines)-2)
	previous := ""
	for _, line := range lines[1 : len(lines)-1] {
		fields := strings.Split(line, "\t")
		if len(fields) != 2 || !validCertificateSerial(fields[0]) || fields[0] <= previous {
			return nil, errors.New("revocation store entries are invalid, duplicated, or unsorted")
		}
		nanos, err := strconv.ParseInt(fields[1], 10, 64)
		if err != nil || nanos <= 0 {
			return nil, errors.New("revocation timestamp is invalid")
		}
		revokedAt := time.Unix(0, nanos).UTC()
		if revokedAt.After(now.Add(5 * time.Minute)) {
			return nil, errors.New("revocation timestamp is unexpectedly in the future")
		}
		entries[fields[0]] = revokedAt
		previous = fields[0]
	}
	return entries, nil
}

func validCertificateSerial(serial string) bool {
	if serial == "" || len(serial) > 40 || strings.ToLower(serial) != serial || (len(serial) > 1 && serial[0] == '0') {
		return false
	}
	for _, char := range serial {
		if (char < '0' || char > '9') && (char < 'a' || char > 'f') {
			return false
		}
	}
	value, ok := new(big.Int).SetString(serial, 16)
	return ok && value.Sign() > 0 && value.BitLen() <= 159
}
