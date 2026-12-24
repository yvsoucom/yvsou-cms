// SPDX-FileCopyrightText: 2024-2026 Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

//go:build linux

package main

import (
	"bufio"
	"bytes"
	"encoding/json"
	"errors"
	"flag"
	"io"
	"log"
	"net"
	"os"
	"path/filepath"
	"regexp"
	"sync"
	"syscall"
	"time"
	"unicode/utf8"
)

const (
	controlSocketName        = "@yvsou-plugin-supervisor-control"
	maxMessageBytes          = 64 * 1024
	maxConcurrentConnections = 32
	protocolVersion          = 1

	heartbeatFreshness     = 90 * time.Second
	maxHeartbeatFutureSkew = 5 * time.Second
)

var (
	idPattern     = regexp.MustCompile(`^[A-Za-z0-9][A-Za-z0-9._:-]{0,127}$`)
	pluginPattern = regexp.MustCompile(`^[a-z][a-z0-9_-]{1,63}// SPDX-FileCopyrightText: 2024-2026 Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

//go:build linux

package main

import (
	"bufio"
	"bytes"
	"encoding/json"
	"errors"
	"flag"
	"io"
	"log"
	"net"
	"os"
	"path/filepath"
	"regexp"
	"sync"
	"syscall"
	"time"
	"unicode/utf8"
)

const (
	controlSocketName        = "@yvsou-plugin-supervisor-control"
	maxMessageBytes          = 64 * 1024
	maxConcurrentConnections = 32
	protocolVersion          = 1

	heartbeatFreshness     = 90 * time.Second
	maxHeartbeatFutureSkew = 5 * time.Second
)

var (
	idPattern     = regexp.MustCompile(`^[A-Za-z0-9][A-Za-z0-9._:-]{0,127}$`)
	)
	instanceSecretPattern = regexp.MustCompile(`^[A-Za-z0-9_-]{43}// SPDX-FileCopyrightText: 2024-2026 Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

//go:build linux

package main

import (
	"bufio"
	"bytes"
	"encoding/json"
	"errors"
	"flag"
	"io"
	"log"
	"net"
	"os"
	"path/filepath"
	"regexp"
	"sync"
	"syscall"
	"time"
	"unicode/utf8"
)

const (
	controlSocketName        = "@yvsou-plugin-supervisor-control"
	maxMessageBytes          = 64 * 1024
	maxConcurrentConnections = 32
	protocolVersion          = 1

	heartbeatFreshness     = 90 * time.Second
	maxHeartbeatFutureSkew = 5 * time.Second
)

var (
	idPattern     = regexp.MustCompile(`^[A-Za-z0-9][A-Za-z0-9._:-]{0,127}$`)
	)
)

type request struct {
	ProtocolVersion int    `json:"protocol_version"`
	RequestID       string `json:"request_id"`
	IdempotencyKey  string `json:"idempotency_key"`
	Operation       string `json:"operation"`
	InstanceID      string `json:"instance_id,omitempty"`
	Plugin          string `json:"plugin,omitempty"`
}

type response struct {
	ProtocolVersion int         `json:"protocol_version"`
	RequestID       string      `json:"request_id"`
	Status          string      `json:"status"`
	Code            string      `json:"code"`
	Message         string      `json:"message,omitempty"`
	Data            interface{} `json:"data,omitempty"`
}

type instance struct {
	InstanceID  string `json:"instance_id"`
	Plugin      string `json:"plugin"`
	Status      string `json:"status"`
	HeartbeatAt int64  `json:"heartbeat_at"`
}

type runtimeRegistry struct {
	mu         sync.RWMutex
	generation uint64
	updatedAt  int64
	instances  map[string]instance
}

type server struct {
	registry       *runtimeRegistry
	allowedUID     uint32
	allowedGID     uint32
	issuerTrust    *issuerTrustSet
	issuerRotation *durableIssuerRotationStore
	revocations    *durableRevocationStore
}

func main() {
	allowedUID := flag.Uint("allowed-uid", 0, "exact Core peer UID allowed to connect")
	allowedGID := flag.Uint("allowed-gid", 0, "exact Core peer GID allowed to connect")
	mtlsTrustDomain := flag.String("mtls-trust-domain", "", "SPIFFE trust domain for durable mTLS PKI; requires --mtls-state-dir")
	mtlsStateDir := flag.String("mtls-state-dir", "", "root-owned durable mTLS state directory; requires --mtls-trust-domain")
	flag.Parse()
	if os.Geteuid() != 0 {
		log.Fatal("supervisor must run as root")
	}
	if *allowedUID == 0 || *allowedGID == 0 || *allowedUID > 1<<32-1 || *allowedGID > 1<<32-1 {
		log.Fatal("peer UID/GID must be non-zero and within the platform range")
	}
	if (*mtlsTrustDomain == "") != (*mtlsStateDir == "") {
		log.Fatal("--mtls-trust-domain and --mtls-state-dir must be supplied together")
	}
	var issuerTrust *issuerTrustSet
	var issuerRotation *durableIssuerRotationStore
	var revocations *durableRevocationStore
	if *mtlsTrustDomain != "" {
		if !filepath.IsAbs(*mtlsStateDir) || filepath.Clean(*mtlsStateDir) != *mtlsStateDir {
			log.Fatal("--mtls-state-dir must be an absolute, clean path")
		}
		var err error
		issuerTrust, issuerRotation, revocations, err = loadSupervisorPKI(*mtlsStateDir, *mtlsTrustDomain, 0, time.Now().UTC())
		if err != nil {
			log.Fatalf("load durable mTLS PKI state: %v", err)
		}
		log.Printf("durable mTLS issuer and revocation state restored; certificate issuance and activation remain disabled")
	}
	if err := validateAbstractSocketName(controlSocketName); err != nil {
		log.Fatalf("invalid abstract socket name: %v", err)
	}

	listener, err := net.Listen("unix", controlSocketName)
	if err != nil {
		log.Fatalf("listen on abstract control socket: %v", err)
	}
	defer listener.Close()

	s := &server{registry: newRuntimeRegistry(), allowedUID: uint32(*allowedUID), allowedGID: uint32(*allowedGID), issuerTrust: issuerTrust, issuerRotation: issuerRotation, revocations: revocations}
	connections := make(chan struct{}, maxConcurrentConnections)
	log.Printf("control socket ready; only configured Core UID/GID may connect")
	for {
		conn, err := listener.Accept()
		if err != nil {
			if ne, ok := err.(net.Error); ok && ne.Temporary() {
				log.Printf("temporary accept error: %v", ne)
				time.Sleep(100 * time.Millisecond)
				continue
			}
			log.Fatalf("accept: %v", err)
		}
		select {
		case connections <- struct{}{}:
			go func() {
				defer func() { <-connections }()
				s.handle(conn)
			}()
		default:
			_ = conn.Close()
			log.Printf("rejected control connection: concurrency limit reached")
		}
	}
}

func validateAbstractSocketName(name string) error {
	// Go's Linux Unix listener maps a leading '@' to the kernel's abstract
	// namespace (the first sun_path byte is NUL). Keep names deliberately
	// narrow and bounded; abstract names have no filesystem permissions.
	if len(name) < 2 || len(name) > 108 || name[0] != '@' {
		return errors.New("name must start with @ and fit in sun_path")
	}
	for _, r := range name[1:] {
		if !((r >= 'a' && r <= 'z') || (r >= 'A' && r <= 'Z') ||
			(r >= '0' && r <= '9') || r == '.' || r == '_' || r == '-') {
			return errors.New("name contains an unsupported character")
		}
	}
	return nil
}

func (s *server) handle(conn net.Conn) {
	defer conn.Close()
	_ = conn.SetDeadline(time.Now().Add(3 * time.Second))
	uid, gid, err := peerCredentials(conn)
	if err != nil || uid != s.allowedUID || gid != s.allowedGID {
		log.Printf("rejected control connection: peer credential mismatch")
		return
	}

	body, err := readRequestFrame(conn)
	if err != nil || len(body) == 0 || !utf8.Valid(body) {
		s.write(conn, response{Status: "error", Code: "invalid_request", Message: "request frame is missing, oversized, or invalid UTF-8"})
		return
	}
	req, err := decodeRequest(body)
	if err != nil {
		s.write(conn, response{Status: "error", Code: "invalid_request", Message: "request JSON is malformed or contains unsupported fields"})
		return
	}
	resp := s.dispatch(req)
	resp.RequestID = req.RequestID
	s.write(conn, resp)
	log.Printf("control request request_id=%q operation=%q result=%q", req.RequestID, req.Operation, resp.Code)
}

// readRequestFrame reads exactly one newline-terminated request without waiting
// for the peer to close or half-close the connection. The newline is not part
// of the JSON payload and the frame is bounded before it is returned.
func readRequestFrame(source io.Reader) ([]byte, error) {
	reader := bufio.NewReaderSize(source, maxMessageBytes)
	frame, err := reader.ReadSlice('\n')
	if err != nil {
		return nil, err
	}
	if len(frame) < 2 || len(frame) > maxMessageBytes {
		return nil, errors.New("request frame has invalid length")
	}
	return frame[:len(frame)-1], nil
}

func peerCredentials(conn net.Conn) (uint32, uint32, error) {
	unixConn, ok := conn.(*net.UnixConn)
	if !ok {
		return 0, 0, errors.New("not a Unix connection")
	}
	raw, err := unixConn.SyscallConn()
	if err != nil {
		return 0, 0, err
	}
	var cred *syscall.Ucred
	var controlErr error
	if err := raw.Control(func(fd uintptr) {
		cred, controlErr = syscall.GetsockoptUcred(int(fd), syscall.SOL_SOCKET, syscall.SO_PEERCRED)
	}); err != nil {
		return 0, 0, err
	}
	if controlErr != nil || cred == nil {
		return 0, 0, errors.New("peer credentials unavailable")
	}
	return cred.Uid, cred.Gid, nil
}

func decodeRequest(body []byte) (request, error) {
	var req request
	if err := rejectDuplicateJSONKeys(body); err != nil {
		return req, err
	}
	decoder := json.NewDecoder(bytes.NewReader(body))
	decoder.DisallowUnknownFields()
	if err := decoder.Decode(&req); err != nil {
		return req, err
	}
	if err := decoder.Decode(new(interface{})); err != io.EOF {
		return req, errors.New("trailing JSON value")
	}
	if req.ProtocolVersion != protocolVersion || !idPattern.MatchString(req.RequestID) ||
		!idPattern.MatchString(req.IdempotencyKey) {
		return req, errors.New("invalid protocol envelope")
	}
	switch req.Operation {
	case "list":
		if req.InstanceID != "" || req.Plugin != "" {
			return req, errors.New("list does not accept instance or plugin fields")
		}
	case "status":
		if !idPattern.MatchString(req.InstanceID) || req.Plugin != "" {
			return req, errors.New("status requires only a valid instance ID")
		}
	case "prepare":
		if !pluginPattern.MatchString(req.Plugin) || req.InstanceID != "" {
			return req, errors.New("prepare requires only a valid plugin slug")
		}
	case "start", "stop", "remove", "rotate_identity":
		if !idPattern.MatchString(req.InstanceID) || req.Plugin != "" {
			return req, errors.New("lifecycle operation requires only a valid instance ID")
		}
	default:
		return req, errors.New("unsupported control operation")
	}
	return req, nil
}

func rejectDuplicateJSONKeys(data []byte) error {
	decoder := json.NewDecoder(bytes.NewReader(data))
	if err := consumeJSONValue(decoder); err != nil {
		return err
	}
	if _, err := decoder.Token(); err != io.EOF {
		return errors.New("JSON contains trailing data")
	}
	return nil
}

func consumeJSONValue(decoder *json.Decoder) error {
	token, err := decoder.Token()
	if err != nil {
		return err
	}
	delimiter, ok := token.(json.Delim)
	if !ok {
		return nil
	}
	switch delimiter {
	case '{':
		seen := make(map[string]struct{})
		for decoder.More() {
			keyToken, err := decoder.Token()
			if err != nil {
				return err
			}
			key, ok := keyToken.(string)
			if !ok {
				return errors.New("JSON object key is not a string")
			}
			if _, exists := seen[key]; exists {
				return errors.New("JSON object contains a duplicate key")
			}
			seen[key] = struct{}{}
			if err := consumeJSONValue(decoder); err != nil {
				return err
			}
		}
		_, err := decoder.Token()
		return err
	case '[':
		for decoder.More() {
			if err := consumeJSONValue(decoder); err != nil {
				return err
			}
		}
		_, err := decoder.Token()
		return err
	default:
		return errors.New("unexpected JSON delimiter")
	}
}

func newRuntimeRegistry() *runtimeRegistry {
	return &runtimeRegistry{instances: make(map[string]instance)}
}

// rebuild validates a complete observed runtime snapshot before publishing it.
// The swap is atomic: readers see either the old complete snapshot or the new one.
func (r *runtimeRegistry) rebuild(items []instance) error {
	if len(items) > 256 {
		return errors.New("runtime snapshot exceeds instance limit")
	}
	next := make(map[string]instance, len(items))
	for _, item := range items {
		if !idPattern.MatchString(item.InstanceID) || !pluginPattern.MatchString(item.Plugin) ||
			!validStatus(item.Status) || item.HeartbeatAt <= 0 {
			return errors.New("runtime instance is invalid")
		}
		if _, exists := next[item.InstanceID]; exists {
			return errors.New("runtime snapshot contains duplicate instance IDs")
		}
		next[item.InstanceID] = item
	}
	r.mu.Lock()
	defer r.mu.Unlock()
	r.instances = next
	r.generation++
	r.updatedAt = time.Now().Unix()
	return nil
}

func (r *runtimeRegistry) snapshot() (uint64, int64, []instance) {
	r.mu.RLock()
	defer r.mu.RUnlock()
	items := make([]instance, 0, len(r.instances))
	for _, item := range r.instances {
		items = append(items, item)
	}
	return r.generation, r.updatedAt, items
}

func (r *runtimeRegistry) get(id string) (instance, bool) {
	r.mu.RLock()
	defer r.mu.RUnlock()
	item, ok := r.instances[id]
	return item, ok
}

func (s *server) dispatch(req request) response {
	switch req.Operation {
	case "prepare", "start", "stop", "remove", "rotate_identity":
		return response{ProtocolVersion: protocolVersion, Status: "error", Code: "lifecycle_disabled", Message: "lifecycle operations are disabled until the production backend and end-to-end security checks are complete"}
	}
	generation, updatedAt, instances := s.registry.snapshot()
	if req.Operation == "list" {
		items := make([]map[string]interface{}, 0, len(instances))
		for _, item := range instances {
			items = append(items, safeInstance(item))
		}
		return response{ProtocolVersion: protocolVersion, Status: "ok", Code: "ok", Data: map[string]interface{}{
			"generation": generation, "updated_at": updatedAt, "instances": items,
		}}
	}
	item, ok := s.registry.get(req.InstanceID)
	if ok {
		return response{ProtocolVersion: protocolVersion, Status: "ok", Code: "ok", Data: safeInstance(item)}
	}
	return response{ProtocolVersion: protocolVersion, Status: "error", Code: "instance_not_found", Message: "instance was not found"}
}

func validStatus(status string) bool {
	switch status {
	case "running", "starting", "stopping", "stopped", "failed":
		return true
	default:
		return false
	}
}

func safeInstance(item instance) map[string]interface{} {
	status := item.Status
	heartbeatAge := time.Since(time.Unix(item.HeartbeatAt, 0))
	if (status == "running" || status == "starting") &&
		(heartbeatAge > heartbeatFreshness || heartbeatAge < -maxHeartbeatFutureSkew) {
		status = "stale"
	}
	return map[string]interface{}{
		"instance_id": item.InstanceID, "plugin": item.Plugin,
		"status": status, "heartbeat_at": item.HeartbeatAt,
	}
}

func (s *server) write(conn net.Conn, resp response) {
	resp.ProtocolVersion = protocolVersion
	data, err := json.Marshal(resp)
	if err != nil || len(data)+1 > maxMessageBytes {
		data = []byte(`{"protocol_version":1,"status":"error","code":"internal_error"}`)
	}
	data = append(data, '\n')
	_, _ = conn.Write(data)
}
