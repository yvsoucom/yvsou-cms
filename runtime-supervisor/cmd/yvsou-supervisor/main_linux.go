// SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

//go:build linux

package main

import (
	"bytes"
	"crypto/ecdh"
	"crypto/ed25519"
	"crypto/rand"
	"encoding/base64"
	"encoding/binary"
	"encoding/hex"
	"encoding/json"
	"errors"
	"flag"
	"fmt"
	"io"
	"net"
	"os"
	"os/signal"
	"path/filepath"
	"regexp"
	"strings"
	"syscall"
	"time"
)

const (
	protocolVersion = 1
	maxFrame        = 64 * 1024
	maxSafeInteger  = int64(9007199254740991)
)

var (
	uuidV4 = regexp.MustCompile(`\A[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-4[0-9a-fA-F]{3}-[89aAbB][0-9a-fA-F]{3}-[0-9a-fA-F]{12}\z`)
	pluginID = regexp.MustCompile(`\A[A-Za-z][A-Za-z0-9_-]{0,63}\z`)
	digest = regexp.MustCompile(`\A[a-f0-9]{64}\z`)
	keyIDPattern = regexp.MustCompile(`\A[A-Za-z0-9_-]{1,64}\z`)
)

type request struct {
	Protocol       int    `json:"protocol"`
	RequestID      string `json:"request_id"`
	IdempotencyKey string `json:"idempotency_key"`
	Operation      string `json:"operation"`
	PluginID       string `json:"plugin_id"`
	Generation     int64  `json:"generation"`
	PackageDigest  string `json:"package_digest"`
	ManifestDigest string `json:"manifest_digest,omitempty"`
	CredentialVersion int64 `json:"credential_version,omitempty"`
	Challenge      string `json:"challenge,omitempty"`
	CredentialKeyID string `json:"credential_key_id,omitempty"`
	CredentialEnc string `json:"credential_enc,omitempty"`
	CredentialCiphertext string `json:"credential_ciphertext,omitempty"`
}

type response struct {
	Protocol            int    `json:"protocol"`
	RequestID           string `json:"request_id"`
	Status              string `json:"status"`
	PluginID             string `json:"plugin_id"`
	Generation           int64  `json:"generation"`
	PackageDigest        string `json:"package_digest"`
	CredentialVersion    int64  `json:"credential_version,omitempty"`
	SupervisorInstanceID string `json:"supervisor_instance_id"`
	ObservedAt           string `json:"observed_at"`
	KeyID                string `json:"key_id"`
	Signature            string `json:"signature"`
}

type server struct {
	allowedUID uint32
	allowedGID uint32
	keyID      string
	privateKey ed25519.PrivateKey
	instanceID string
	credentialPrivateKeys map[string]*ecdh.PrivateKey
	journal *operationJournal
	connSlots chan struct{}
}

func main() {
	socket := flag.String("socket", "/run/yvsou-plugin-supervisor/control.sock", "administrator-managed Unix socket path")
	allowedUID := flag.Uint("core-uid", ^uint(0), "UID allowed to call the control socket (required)")
	allowedGID := flag.Uint("core-gid", ^uint(0), "group owning the control socket (required)")
	keyPath := flag.String("signing-key", "/etc/yvsou/plugin-supervisor/signing-key", "root-managed raw Ed25519 private key file (32-byte seed or 64-byte key)")
	keyID := flag.String("key-id", "primary-2026", "pre-pinned signing key identifier")
	stateDir := flag.String("state-dir", "/var/lib/yvsou-plugin-supervisor", "administrator-created root-owned state directory")
	credentialKeyPath := flag.String("credential-key", "", "administrator-provisioned root-owned X25519 credential decryption key")
	credentialKeyID := flag.String("credential-key-id", "", "out-of-band-pinned credential encryption key ID")
	printCredentialPublicKey := flag.Bool("print-credential-public-key", false, "print the public half of the configured credential key for out-of-band Core pinning")
	flag.Parse()

	if os.Geteuid() != 0 || *allowedUID > 1<<32-1 || *allowedGID > 1<<32-1 || !keyIDPattern.MatchString(*keyID) {
		fatal("invalid peer UID or signing key ID")
	}
	key, err := loadPrivateKey(*keyPath)
	if err != nil {
		fatal("cannot load signing key")
	}
	credentialPrivateKeys := make(map[string]*ecdh.PrivateKey)
	if (*credentialKeyPath == "") != (*credentialKeyID == "") {
		fatal("credential key paths and IDs must be configured together")
	}
	if *credentialKeyPath != "" {
		var keyErr error
		credentialPrivateKeys, keyErr = loadCredentialPrivateKeyRing(*credentialKeyPath, *credentialKeyID)
		if keyErr != nil {
			fatal("cannot load credential key ring")
		}
		if *printCredentialPublicKey {
			keyIDs := strings.Split(*credentialKeyID, ",")
			for _, id := range keyIDs {
				fmt.Printf("%s %s\n", id, base64.RawURLEncoding.EncodeToString(credentialPrivateKeys[id].PublicKey().Bytes()))
			}
			return
		}
	} else if *printCredentialPublicKey {
		fatal("credential key paths and IDs are required to print public keys")
	}
	instanceID, err := loadOrCreateInstanceID(*stateDir)
	if err != nil {
		fatal("cannot load supervisor state")
	}
	journal, err := openOperationJournal(*stateDir)
	if err != nil {
		fatal("cannot open supervisor operation journal")
	}
	defer journal.Close()
	s := &server{allowedUID: uint32(*allowedUID), allowedGID: uint32(*allowedGID), keyID: *keyID, privateKey: key, instanceID: instanceID, credentialPrivateKeys: credentialPrivateKeys, journal: journal, connSlots: make(chan struct{}, 32)}

	if err := s.serve(*socket, uint32(*allowedGID)); err != nil {
		fatal("supervisor stopped")
	}
}



func loadOrCreateInstanceID(dir string) (string, error) {
	if !filepath.IsAbs(dir) || filepath.Clean(dir) != dir {
		return "", errors.New("state directory must be a clean absolute path")
	}
	resolved, err := filepath.EvalSymlinks(dir)
	if err != nil || resolved != dir {
		return "", errors.New("state directory must not traverse symlinks")
	}
	info, err := os.Lstat(dir)
	if err != nil || !info.IsDir() || info.Mode()&os.ModeSymlink != 0 {
		return "", errors.New("state directory must be pre-created")
	}
	stat, ok := info.Sys().(*syscall.Stat_t)
	if !ok || stat.Uid != 0 || info.Mode().Perm()&0022 != 0 {
		return "", errors.New("state directory must be root-owned and not group/world writable")
	}

	path := filepath.Join(dir, "instance-id")
	file, err := os.OpenFile(path, os.O_RDONLY|syscall.O_NOFOLLOW, 0)
	if err == nil {
		defer file.Close()
		openedInfo, statErr := file.Stat()
		if statErr != nil || !openedInfo.Mode().IsRegular() || openedInfo.Mode().Perm() != 0600 ||
			openedInfo.Size() < 32 || openedInfo.Size() > 33 {
			return "", errors.New("unsafe supervisor identity file")
		}
		openedStat, ok := openedInfo.Sys().(*syscall.Stat_t)
		if !ok || openedStat.Uid != 0 || openedStat.Nlink != 1 {
			return "", errors.New("supervisor identity file ownership or link count invalid")
		}
		value, readErr := io.ReadAll(io.LimitReader(file, 34))
		if readErr != nil {
			return "", readErr
		}
		id := strings.TrimSuffix(string(value), "\n")
		if !regexp.MustCompile(`\A[a-f0-9]{32}\z`).MatchString(id) {
			return "", errors.New("invalid persisted supervisor identity")
		}
		return id, nil
	}
	if !os.IsNotExist(err) {
		return "", err
	}

	random := make([]byte, 16)
	if _, err := rand.Read(random); err != nil {
		return "", err
	}
	id := hex.EncodeToString(random)
	created, err := os.OpenFile(path, os.O_WRONLY|os.O_CREATE|os.O_EXCL|syscall.O_NOFOLLOW, 0600)
	if err != nil {
		return "", err
	}
	if _, err := created.WriteString(id + "\n"); err != nil {
		created.Close()
		_ = os.Remove(path)
		return "", err
	}
	if err := created.Sync(); err != nil {
		created.Close()
		_ = os.Remove(path)
		return "", err
	}
	if err := created.Close(); err != nil {
		_ = os.Remove(path)
		return "", err
	}

	// Persist the directory entry as well as the file contents so a sudden
	// power loss cannot silently discard the newly created identity.
	dirHandle, err := os.Open(dir)
	if err != nil {
		return "", err
	}
	defer dirHandle.Close()
	if err := dirHandle.Sync(); err != nil {
		return "", err
	}
	return id, nil
}

func loadPrivateKey(path string) (ed25519.PrivateKey, error) {
	if !filepath.IsAbs(path) || filepath.Clean(path) != path {
		return nil, errors.New("key path must be a clean absolute path")
	}
	parent := filepath.Dir(path)
	resolvedParent, err := filepath.EvalSymlinks(parent)
	if err != nil || resolvedParent != parent {
		return nil, errors.New("key directory must not traverse symlinks")
	}
	parentInfo, err := os.Lstat(parent)
	if err != nil || !parentInfo.IsDir() || parentInfo.Mode()&os.ModeSymlink != 0 {
		return nil, errors.New("key parent must be a real directory")
	}
	if parentStat, ok := parentInfo.Sys().(*syscall.Stat_t); !ok ||
		parentStat.Uid != 0 || parentInfo.Mode().Perm()&0022 != 0 {
		return nil, errors.New("key parent must be root-owned and not group/world writable")
	}

	// Open the final path without following symlinks, then validate the opened
	// file descriptor. This avoids trusting a prior Lstat followed by ReadFile.
	file, err := os.OpenFile(path, os.O_RDONLY|syscall.O_NOFOLLOW, 0)
	if err != nil {
		return nil, errors.New("cannot safely open signing key")
	}
	defer file.Close()
	info, err := file.Stat()
	if err != nil || !info.Mode().IsRegular() || (info.Mode().Perm() != 0600 && info.Mode().Perm() != 0400) {
		return nil, errors.New("unsafe signing key file")
	}
	st, ok := info.Sys().(*syscall.Stat_t)
	if !ok || st.Uid != 0 || st.Nlink != 1 ||
		(info.Size() != ed25519.SeedSize && info.Size() != ed25519.PrivateKeySize) {
		return nil, errors.New("signing key ownership, link count, or size invalid")
	}
	raw, err := io.ReadAll(io.LimitReader(file, ed25519.PrivateKeySize+1))
	if err != nil || (len(raw) != ed25519.SeedSize && len(raw) != ed25519.PrivateKeySize) {
		zeroCredentialBytes(raw)
		return nil, errors.New("invalid Ed25519 private key file")
	}
	var privateKey ed25519.PrivateKey
	if len(raw) == ed25519.SeedSize {
		privateKey = ed25519.NewKeyFromSeed(raw)
	} else {
		privateKey = ed25519.PrivateKey(bytes.Clone(raw))
	}
	zeroCredentialBytes(raw)
	return privateKey, nil
}

func (s *server) serve(path string, socketGID uint32) error {
	if !filepath.IsAbs(path) || filepath.Clean(path) != path {
		return errors.New("socket path must be a clean absolute path")
	}
	parent := filepath.Dir(path)
	resolvedParent, resolveErr := filepath.EvalSymlinks(parent)
	if resolveErr != nil || resolvedParent != parent {
		return errors.New("socket parent must not traverse symlinks")
	}
	parentInfo, parentErr := os.Lstat(parent)
	if parentErr != nil || !parentInfo.IsDir() || parentInfo.Mode()&os.ModeSymlink != 0 {
		return errors.New("socket parent must be a real administrator-created directory")
	}
	parentStat, parentOK := parentInfo.Sys().(*syscall.Stat_t)
	if !parentOK || parentStat.Uid != 0 || parentInfo.Mode().Perm()&0022 != 0 {
		return errors.New("socket parent must be root-owned and not group/world writable")
	}
	if info, err := os.Lstat(path); err == nil {
		if info.Mode()&os.ModeSocket == 0 {
			return errors.New("refusing to replace non-socket path")
		}
		return errors.New("stale socket requires administrator cleanup")
	} else if !os.IsNotExist(err) {
		return err
	}

	listener, err := net.Listen("unix", path)
	if err != nil {
		return err
	}
	defer listener.Close()
	defer os.Remove(path)
	if err := os.Chown(path, 0, int(socketGID)); err != nil {
		return err
	}
	if err := os.Chmod(path, 0660); err != nil {
		return err
	}

	stop := make(chan os.Signal, 1)
	signal.Notify(stop, syscall.SIGTERM, syscall.SIGINT)
	go func() { <-stop; _ = listener.Close() }()

	for {
		conn, err := listener.Accept()
		if err != nil {
			if errors.Is(err, net.ErrClosed) {
				return nil
			}
			continue
		}
		select {
		case s.connSlots <- struct{}{}:
			go s.handle(conn)
		default:
			_ = conn.Close()
		}
	}
}

func (s *server) handle(conn net.Conn) {
	defer conn.Close()
	defer func() { <-s.connSlots }()
	unixConn, ok := conn.(*net.UnixConn)
	if !ok {
		return
	}
	raw, err := unixConn.SyscallConn()
	if err != nil {
		return
	}
	var peerUID uint32
	var peerGID uint32
	var peerErr error
	if err := raw.Control(func(fd uintptr) {
		cred, e := syscall.GetsockoptUcred(int(fd), syscall.SOL_SOCKET, syscall.SO_PEERCRED)
		if e != nil {
			peerErr = e
			return
		}
		peerUID = cred.Uid
		peerGID = cred.Gid
	}); err != nil || peerErr != nil || peerUID != s.allowedUID || peerGID != s.allowedGID {
		return
	}

	_ = conn.SetDeadline(time.Now().Add(3 * time.Second))
	var header [4]byte
	if _, err := io.ReadFull(conn, header[:]); err != nil {
		return
	}
	n := binary.BigEndian.Uint32(header[:])
	if n == 0 || n > maxFrame {
		return
	}
	frame := make([]byte, n)
	if _, err := io.ReadFull(conn, frame); err != nil {
		return
	}
	req, err := decodeRequest(frame)
	if err != nil {
		return
	}
	resp := s.respond(req)
	encoded, err := canonicalResponseBytes(resp)
	if err != nil || len(encoded) > maxFrame {
		return
	}
	var out [4]byte
	binary.BigEndian.PutUint32(out[:], uint32(len(encoded)))
	if _, err := conn.Write(out[:]); err != nil {
		return
	}
	_, _ = conn.Write(encoded)
}


func rejectDuplicateKeys(raw []byte) error {
	dec := json.NewDecoder(bytes.NewReader(raw))
	dec.UseNumber()
	if err := consumeJSONValue(dec); err != nil {
		return err
	}
	if _, err := dec.Token(); err != io.EOF {
		return errors.New("trailing JSON token")
	}
	return nil
}

func consumeJSONValue(dec *json.Decoder) error {
	token, err := dec.Token()
	if err != nil {
		return err
	}
	delim, compound := token.(json.Delim)
	if !compound {
		return nil
	}
	switch delim {
	case '{':
		seen := make(map[string]struct{})
		for dec.More() {
			keyToken, err := dec.Token()
			if err != nil {
				return err
			}
			key, ok := keyToken.(string)
			if !ok {
				return errors.New("object key is not a string")
			}
			if _, exists := seen[key]; exists {
				return errors.New("duplicate JSON object key")
			}
			seen[key] = struct{}{}
			if err := consumeJSONValue(dec); err != nil {
				return err
			}
		}
		end, err := dec.Token()
		if err != nil || end != json.Delim('}') {
			return errors.New("malformed JSON object")
		}
	case '[':
		for dec.More() {
			if err := consumeJSONValue(dec); err != nil {
				return err
			}
		}
		end, err := dec.Token()
		if err != nil || end != json.Delim(']') {
			return errors.New("malformed JSON array")
		}
	default:
		return errors.New("unexpected JSON delimiter")
	}
	return nil
}

func decodeRequest(frame []byte) (request, error) {
	if err := rejectDuplicateKeys(frame); err != nil {
		return request{}, err
	}
	// encoding/json matches struct fields case-insensitively. Require the
	// protocol's exact wire names and reject nulls so alternate spellings or
	// null-as-zero values cannot change request interpretation.
	var fields map[string]json.RawMessage
	if err := json.Unmarshal(frame, &fields); err != nil {
		return request{}, err
	}
	allowed := map[string]struct{}{
		"protocol": {}, "request_id": {}, "idempotency_key": {},
		"operation": {}, "plugin_id": {}, "generation": {},
		"package_digest": {}, "manifest_digest": {},
		"credential_version": {}, "challenge": {}, "credential_key_id": {},
		"credential_enc": {}, "credential_ciphertext": {},
	}
	for name, value := range fields {
		if _, ok := allowed[name]; !ok {
			return request{}, errors.New("unknown or non-canonical request field")
		}
		if bytes.Equal(bytes.TrimSpace(value), []byte("null")) {
			return request{}, errors.New("null request field")
		}
	}
	var req request
	dec := json.NewDecoder(bytes.NewReader(frame))
	dec.DisallowUnknownFields()
	if err := dec.Decode(&req); err != nil {
		return req, err
	}
	if err := dec.Decode(new(any)); err != io.EOF {
		return req, errors.New("trailing JSON data")
	}
	if req.Protocol != protocolVersion || !uuidV4.MatchString(req.RequestID) ||
		!pluginID.MatchString(req.PluginID) || req.Generation < 0 || req.Generation > maxSafeInteger ||
		!digest.MatchString(req.PackageDigest) {
		return req, errors.New("invalid common request fields")
	}
	if req.IdempotencyKey != "" && !uuidV4.MatchString(req.IdempotencyKey) {
		return req, errors.New("invalid idempotency key")
	}
	switch req.Operation {
	case "inspect", "health":
		if req.IdempotencyKey != "" || req.ManifestDigest != "" || req.CredentialVersion != 0 || req.Challenge != "" || req.CredentialKeyID != "" || req.CredentialEnc != "" || req.CredentialCiphertext != "" {
			return req, errors.New("unexpected operation fields")
		}
	case "provision":
		if !uuidV4.MatchString(req.IdempotencyKey) || !digest.MatchString(req.ManifestDigest) ||
			req.CredentialVersion != 0 || req.Challenge != "" || req.CredentialKeyID != "" || req.CredentialEnc != "" || req.CredentialCiphertext != "" {
			return req, errors.New("invalid provision fields")
		}
	case "verify":
		challenge, err := base64.RawURLEncoding.DecodeString(req.Challenge)
		if !uuidV4.MatchString(req.IdempotencyKey) || req.CredentialVersion < 1 || req.CredentialVersion > maxSafeInteger ||
			err != nil || len(challenge) != 32 || base64.RawURLEncoding.EncodeToString(challenge) != req.Challenge ||
			req.ManifestDigest != "" || req.CredentialKeyID != "" || req.CredentialEnc != "" || req.CredentialCiphertext != "" {
			return req, errors.New("invalid verify fields")
		}
	case "stop", "remove_code":
		if !uuidV4.MatchString(req.IdempotencyKey) || req.ManifestDigest != "" ||
			req.CredentialVersion != 0 || req.Challenge != "" || req.CredentialKeyID != "" || req.CredentialEnc != "" || req.CredentialCiphertext != "" {
			return req, errors.New("invalid state-change fields")
		}
	case "deliver_database_credential":
		enc, encErr := base64.RawURLEncoding.DecodeString(req.CredentialEnc)
		ciphertext, ciphertextErr := base64.RawURLEncoding.DecodeString(req.CredentialCiphertext)
		if !uuidV4.MatchString(req.IdempotencyKey) || req.CredentialVersion < 1 || req.CredentialVersion > maxSafeInteger ||
			!keyIDPattern.MatchString(req.CredentialKeyID) || encErr != nil || len(enc) != 32 ||
			base64.RawURLEncoding.EncodeToString(enc) != req.CredentialEnc || ciphertextErr != nil ||
			len(ciphertext) < 16 || len(ciphertext) > maxFrame ||
			base64.RawURLEncoding.EncodeToString(ciphertext) != req.CredentialCiphertext ||
			req.ManifestDigest != "" || req.Challenge != "" {
			return req, errors.New("invalid credential envelope fields")
		}
	default:
		return req, errors.New("unknown operation")
	}
	return req, nil
}

func (s *server) respond(req request) response {
	status := "unavailable"
	if req.Operation == "inspect" {
		if s.journal == nil {
			status = "unavailable"
		} else if state, exists := s.journal.Lookup(req.PluginID); !exists {
			status = "not_found"
		} else if req.Generation != state.Generation || req.PackageDigest != state.PackageDigest {
			status = "stale_generation"
		}
	} else if req.Operation == "health" {
		status = "unavailable"
	} else if s.journal != nil {
		record, retry, err := s.journal.Begin(req)
		if err != nil {
			switch err.Error() {
			case "stale generation", "stale generation or unknown plugin":
				status = "stale_generation"
			case "idempotency conflict", "generation digest conflict", "generation already provisioned", "credential version conflict":
				status = "conflict"
			default:
				status = "rejected"
			}
		} else if retry {
			if record.Status == "in_progress" {
				// Interrupted intents are never replayed as successful work.
				// Reconciliation requires a real driver and host-state inspection.
				status = "unavailable"
			} else {
				status = record.Status
			}
		} else {
			if req.Operation == "deliver_database_credential" {
				// Authenticate/decrypt the HPKE envelope, then immediately erase
				// the plaintext. No credential broker or workload secret handoff
				// exists yet, so successful decryption is never delivery success.
				plaintext, decryptErr := s.decryptCredentialRequest(req)
				if decryptErr != nil {
					if err := s.journal.Complete(req.IdempotencyKey, "rejected"); err != nil {
						status = "internal_error"
					} else {
						status = "rejected"
					}
				} else {
					zeroCredentialBytes(plaintext)
					if err := s.journal.Complete(req.IdempotencyKey, "unavailable"); err != nil {
						status = "internal_error"
					}
				}
			} else {
				// The journal records the attempt, but no operation is acknowledged
				// until a fixed host driver and post-action verification exist.
				if err := s.journal.Complete(req.IdempotencyKey, "unavailable"); err != nil {
					status = "internal_error"
				}
			}
		}
	}

	r := response{
		Protocol: protocolVersion, RequestID: req.RequestID, Status: status,
		PluginID: req.PluginID, Generation: req.Generation, PackageDigest: req.PackageDigest,
		CredentialVersion: req.CredentialVersion,
		SupervisorInstanceID: s.instanceID, ObservedAt: time.Now().UTC().Format("2006-01-02T15:04:05Z"),
		KeyID: s.keyID,
	}
	unsigned, err := json.Marshal(r)
	if err != nil {
		return response{}
	}
	var payload map[string]any
	if err := json.Unmarshal(unsigned, &payload); err != nil {
		return response{}
	}
	delete(payload, "signature")
	canonical, err := json.Marshal(payload)
	if err != nil {
		return response{}
	}
	r.Signature = base64.RawURLEncoding.EncodeToString(ed25519.Sign(s.privateKey, canonical))
	return r
}

// canonicalResponseBytes serializes the signed response with lexicographically
// sorted object keys. This is the restricted canonical JSON representation
// verified by Core; the wire frame is canonical too, making duplicate keys and
// alternate encodings detectable by the client.
func canonicalResponseBytes(resp response) ([]byte, error) {
	raw, err := json.Marshal(resp)
	if err != nil {
		return nil, err
	}
	var fields map[string]json.RawMessage
	if err := json.Unmarshal(raw, &fields); err != nil {
		return nil, err
	}
	return json.Marshal(fields)
}

func fatal(message string) {
	_, _ = fmt.Fprintln(os.Stderr, message)
	os.Exit(1)
}

