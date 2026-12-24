// SPDX-FileCopyrightText: 2026 Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

//go:build linux

package main

import (
	"crypto/aes"
	"crypto/cipher"
	"crypto/rand"
	"encoding/base64"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"net/url"
	"os"
	"path/filepath"
	"sync"
	"syscall"
)

const secretStoreVersion = 1

// supervisorSecret is deliberately never exposed by runtime/status responses.
// Its plaintext exists only in this root-owned process and in the target
// runtime's protected launch credential channel.
type supervisorSecret struct {
	InstanceID string `json:"instance_id"`
	Plugin     string `json:"plugin"`
	Endpoint   string `json:"endpoint"`
	Secret     string `json:"secret"`
	Revoked    bool   `json:"revoked"`
}

type encryptedSecretFile struct {
	Version int    `json:"version"`
	Nonce   string `json:"nonce"`
	Cipher  string `json:"ciphertext"`
}

// fileSecretStore encrypts the complete credential registry with AES-256-GCM.
// The encryption key is a separate root-only file; neither file contains
// plaintext credentials. Writes use fsync + atomic rename.
type fileSecretStore struct {
	mu      sync.Mutex
	state   string
	keyPath string
	aead    cipher.AEAD
	records map[string]supervisorSecret
}

func newFileSecretStore(statePath, keyPath string) (*fileSecretStore, error) {
	if statePath == "" || keyPath == "" || filepath.Clean(statePath) == filepath.Clean(keyPath) {
		return nil, errors.New("distinct secret state and key paths are required")
	}
	key, err := loadOrCreateSupervisorKey(keyPath)
	if err != nil {
		return nil, fmt.Errorf("load Supervisor encryption key: %w", err)
	}
	block, err := aes.NewCipher(key)
	if err != nil {
		return nil, fmt.Errorf("initialize Supervisor secret cipher: %w", err)
	}
	aead, err := cipher.NewGCM(block)
	if err != nil {
		return nil, fmt.Errorf("initialize Supervisor secret AEAD: %w", err)
	}
	store := &fileSecretStore{
		state: filepath.Clean(statePath), keyPath: filepath.Clean(keyPath),
		aead: aead, records: make(map[string]supervisorSecret),
	}
	if err := store.load(); err != nil {
		return nil, err
	}
	return store, nil
}

func loadOrCreateSupervisorKey(path string) ([]byte, error) {
	if err := ensurePrivateDirectory(filepath.Dir(filepath.Clean(path))); err != nil {
		return nil, err
	}
	file, err := os.OpenFile(path, os.O_RDONLY|syscall.O_NOFOLLOW, 0)
	if err == nil {
		defer file.Close()
		info, statErr := file.Stat()
		if statErr != nil || !info.Mode().IsRegular() || info.Mode().Perm()&0077 != 0 {
			return nil, errors.New("Supervisor key file must be regular and mode 0600 or stricter")
		}
		key, readErr := io.ReadAll(io.LimitReader(file, 33))
		if readErr != nil || len(key) != 32 {
			return nil, errors.New("Supervisor key file has an invalid size")
		}
		return key, nil
	}
	if !errors.Is(err, os.ErrNotExist) {
		return nil, err
	}
	var key [32]byte
	if _, err := rand.Read(key[:]); err != nil {
		return nil, err
	}
	file, err = os.OpenFile(path, os.O_WRONLY|os.O_CREATE|os.O_EXCL, 0600)
	if err != nil {
		if errors.Is(err, os.ErrExist) {
			return loadOrCreateSupervisorKey(path)
		}
		return nil, err
	}
	_, writeErr := file.Write(key[:])
	syncErr := file.Sync()
	closeErr := file.Close()
	if writeErr != nil || syncErr != nil || closeErr != nil {
		_ = os.Remove(path)
		return nil, errors.Join(writeErr, syncErr, closeErr)
	}
	return key[:], nil
}

func ensurePrivateDirectory(path string) error {
	if err := os.MkdirAll(path, 0700); err != nil {
		return err
	}
	info, err := os.Lstat(path)
	if err != nil {
		return err
	}
	if !info.IsDir() || info.Mode()&os.ModeSymlink != 0 {
		return errors.New("Supervisor secret directory must be a real directory")
	}
	if info.Mode().Perm()&0077 != 0 {
		if err := os.Chmod(path, 0700); err != nil {
			return errors.New("Supervisor secret directory cannot be restricted to mode 0700")
		}
		info, err = os.Lstat(path)
		if err != nil || !info.IsDir() || info.Mode()&os.ModeSymlink != 0 || info.Mode().Perm()&0077 != 0 {
			return errors.New("Supervisor secret directory must have mode 0700 or stricter")
		}
	}
	return nil
}

func (s *fileSecretStore) load() error {
	file, err := os.OpenFile(s.state, os.O_RDONLY|syscall.O_NOFOLLOW, 0)
	if errors.Is(err, os.ErrNotExist) {
		return nil
	}
	if err != nil {
		return err
	}
	defer file.Close()
	info, err := file.Stat()
	if err != nil || !info.Mode().IsRegular() || info.Mode().Perm()&0077 != 0 {
		return errors.New("Supervisor secret state must be a regular file with mode 0600 or stricter")
	}
	data, err := io.ReadAll(io.LimitReader(file, 4*1024*1024+1))
	if err != nil || len(data) > 4*1024*1024 {
		return errors.New("Supervisor secret state exceeds the size limit")
	}
	var envelope encryptedSecretFile
	if err := json.Unmarshal(data, &envelope); err != nil || envelope.Version != secretStoreVersion {
		return errors.New("Supervisor secret state has an invalid envelope")
	}
	nonce, err := decodeBase64(envelope.Nonce)
	if err != nil || len(nonce) != s.aead.NonceSize() {
		return errors.New("Supervisor secret state has an invalid nonce")
	}
	ciphertext, err := decodeBase64(envelope.Cipher)
	if err != nil {
		return errors.New("Supervisor secret state has invalid ciphertext")
	}
	plaintext, err := s.aead.Open(nil, nonce, ciphertext, []byte("yvsou-plugin-supervisor-secret-store-v1"))
	if err != nil {
		return errors.New("Supervisor secret state authentication failed")
	}
	defer zeroBytes(plaintext)
	var records map[string]supervisorSecret
	if err := json.Unmarshal(plaintext, &records); err != nil || records == nil {
		return errors.New("Supervisor secret state payload is invalid")
	}
	for id, record := range records {
		if id != record.InstanceID || !idPattern.MatchString(id) ||
			!pluginPattern.MatchString(record.Plugin) ||
			(!record.Revoked && (!instanceSecretPattern.MatchString(record.Secret) || !validSecretEndpoint(record.Endpoint))) {
			return errors.New("Supervisor secret state contains invalid credential metadata")
		}
	}
	s.records = records
	return nil
}

func (s *fileSecretStore) Put(record supervisorSecret) error {
	if !idPattern.MatchString(record.InstanceID) || !pluginPattern.MatchString(record.Plugin) ||
		!instanceSecretPattern.MatchString(record.Secret) || !validSecretEndpoint(record.Endpoint) || record.Revoked {
		return errors.New("invalid active Supervisor credential record")
	}
	s.mu.Lock()
	defer s.mu.Unlock()
	if _, exists := s.records[record.InstanceID]; exists {
		return errors.New("Supervisor instance credential already exists")
	}
	s.records[record.InstanceID] = record
	if err := s.persistLocked(); err != nil {
		delete(s.records, record.InstanceID)
		return err
	}
	return nil
}

func (s *fileSecretStore) Get(instanceID string) (supervisorSecret, bool) {
	s.mu.Lock()
	defer s.mu.Unlock()
	record, ok := s.records[instanceID]
	if !ok || record.Revoked {
		return supervisorSecret{}, false
	}
	return record, true
}

func (s *fileSecretStore) Rotate(instanceID, newSecret string) error {
	if !instanceSecretPattern.MatchString(newSecret) {
		return errors.New("invalid replacement Supervisor credential")
	}
	s.mu.Lock()
	defer s.mu.Unlock()
	record, ok := s.records[instanceID]
	if !ok || record.Revoked {
		return errors.New("active Supervisor credential not found")
	}
	old := record
	record.Secret = newSecret
	s.records[instanceID] = record
	if err := s.persistLocked(); err != nil {
		s.records[instanceID] = old
		return err
	}
	return nil
}

func (s *fileSecretStore) Revoke(instanceID string) error {
	s.mu.Lock()
	defer s.mu.Unlock()
	record, ok := s.records[instanceID]
	if !ok || record.Revoked {
		return nil
	}
	old := record
	record.Secret = ""
	record.Endpoint = ""
	record.Revoked = true
	s.records[instanceID] = record
	if err := s.persistLocked(); err != nil {
		s.records[instanceID] = old
		return err
	}
	return nil
}

func (s *fileSecretStore) persistLocked() error {
	plaintext, err := json.Marshal(s.records)
	if err != nil {
		return err
	}
	defer zeroBytes(plaintext)
	nonce := make([]byte, s.aead.NonceSize())
	if _, err := rand.Read(nonce); err != nil {
		return err
	}
	ciphertext := s.aead.Seal(nil, nonce, plaintext, []byte("yvsou-plugin-supervisor-secret-store-v1"))
	envelope := encryptedSecretFile{
		Version: secretStoreVersion,
		Nonce:   encodeBase64(nonce),
		Cipher:  encodeBase64(ciphertext),
	}
	data, err := json.Marshal(envelope)
	if err != nil {
		return err
	}
	return atomicPrivateWrite(s.state, data)
}

func atomicPrivateWrite(path string, data []byte) error {
	dir := filepath.Dir(path)
	if err := ensurePrivateDirectory(dir); err != nil {
		return err
	}
	file, err := os.CreateTemp(dir, ".supervisor-secret-*")
	if err != nil {
		return err
	}
	temp := file.Name()
	defer os.Remove(temp)
	if err := file.Chmod(0600); err != nil {
		file.Close()
		return err
	}
	if _, err := file.Write(data); err != nil {
		file.Close()
		return err
	}
	if err := file.Sync(); err != nil {
		file.Close()
		return err
	}
	if err := file.Close(); err != nil {
		return err
	}
	if err := os.Rename(temp, path); err != nil {
		return err
	}
	directory, err := os.Open(dir)
	if err != nil {
		return err
	}
	defer directory.Close()
	return directory.Sync()
}

func validSecretEndpoint(endpoint string) bool {
	parsed, err := url.Parse(endpoint)
	return err == nil && parsed.Scheme == "https" && parsed.Host != "" &&
		parsed.User == nil && parsed.RawQuery == "" && parsed.Fragment == "" &&
		(parsed.Path == "" || parsed.Path == "/")
}

func encodeBase64(data []byte) string {
	return base64.RawStdEncoding.EncodeToString(data)
}

func decodeBase64(value string) ([]byte, error) {
	return base64.RawStdEncoding.DecodeString(value)
}

func zeroBytes(data []byte) {
	for i := range data {
		data[i] = 0
	}
}
