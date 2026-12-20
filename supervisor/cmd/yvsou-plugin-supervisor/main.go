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
	"strings"
	"syscall"
	"time"
	"unicode/utf8"
)

const (
	maxMessageBytes = 64 * 1024
	protocolVersion = 1

	heartbeatFreshness     = 90 * time.Second
	maxHeartbeatFutureSkew = 5 * time.Second
)

var (
	idPattern     = regexp.MustCompile(`^[A-Za-z0-9][A-Za-z0-9._:-]{0,127}$`)
	pluginPattern = regexp.MustCompile(`^[a-z][a-z0-9_-]{1,63}$`)
)

type request struct {
	ProtocolVersion int    `json:"protocol_version"`
	RequestID       string `json:"request_id"`
	IdempotencyKey  string `json:"idempotency_key"`
	Operation       string `json:"operation"`
	InstanceID      string `json:"instance_id,omitempty"`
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
	registry   *runtimeRegistry
	allowedUID uint32
	allowedGID uint32
}

func main() {
	socketPath := flag.String("socket", "/run/yvsou/plugin-supervisor/control.sock", "control socket path")
	allowedUID := flag.Uint("allowed-uid", 0, "exact Core peer UID allowed to connect")
	allowedGID := flag.Uint("allowed-gid", 0, "exact Core peer GID allowed to connect")
	flag.Parse()

	if os.Geteuid() != 0 {
		log.Fatal("supervisor must run as root")
	}
	if *allowedUID == 0 || *allowedGID == 0 || *allowedUID > 1<<32-1 || *allowedGID > 1<<32-1 {
		log.Fatal("peer UID/GID must be non-zero and within the platform range")
	}
	if err := validateSocketParent(*socketPath); err != nil {
		log.Fatalf("unsafe socket parent: %v", err)
	}
	if _, err := os.Lstat(*socketPath); err == nil {
		log.Fatal("control socket path already exists; refusing to replace it")
	} else if !errors.Is(err, os.ErrNotExist) {
		log.Fatalf("inspect socket path: %v", err)
	}

	listener, err := net.Listen("unix", *socketPath)
	if err != nil {
		log.Fatalf("listen: %v", err)
	}
	defer listener.Close()
	if err := os.Chmod(*socketPath, 0660); err != nil {
		log.Fatalf("set socket mode: %v", err)
	}
	if err := os.Chown(*socketPath, 0, int(*allowedGID)); err != nil {
		log.Fatalf("set socket group: %v", err)
	}
	defer os.Remove(*socketPath)

	s := &server{registry: newRuntimeRegistry(), allowedUID: uint32(*allowedUID), allowedGID: uint32(*allowedGID)}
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
		go s.handle(conn)
	}
}

func validateSocketParent(path string) error {
	if !filepath.IsAbs(path) || filepath.Clean(path) != path {
		return errors.New("socket path must be absolute and clean")
	}
	parent := filepath.Dir(path)
	fd, err := syscall.Open("/", syscall.O_RDONLY|syscall.O_DIRECTORY|syscall.O_CLOEXEC, 0)
	if err != nil {
		return err
	}
	defer func() { _ = syscall.Close(fd) }()

	relative := strings.TrimPrefix(parent, "/")
	if relative == "" {
		return errors.New("socket parent cannot be filesystem root")
	}
	for _, component := range strings.Split(relative, "/") {
		if component == "" || component == "." || component == ".." {
			return errors.New("socket parent contains an invalid path component")
		}
		nextFD, openErr := syscall.Openat(fd, component,
			syscall.O_RDONLY|syscall.O_DIRECTORY|syscall.O_CLOEXEC|syscall.O_NOFOLLOW, 0)
		if openErr != nil {
			return errors.New("socket parent contains an inaccessible or symlink directory component")
		}
		var st syscall.Stat_t
		statErr := syscall.Fstat(nextFD, &st)
		if statErr != nil {
			syscall.Close(nextFD)
			return statErr
		}
		if st.Uid != 0 || st.Mode&0022 != 0 {
			syscall.Close(nextFD)
			return errors.New("every socket parent component must be root-owned and not writable by group or others")
		}
		syscall.Close(fd)
		fd = nextFD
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
	reader := bufio.NewReaderSize(source, maxMessageBytes+1)
	frame, err := reader.ReadSlice('\n')
	if err != nil {
		return nil, err
	}
	if len(frame) < 2 || len(frame) > maxMessageBytes+1 {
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
	if req.Operation != "status" && req.Operation != "list" {
		return req, errors.New("operation is not available in read-only phase")
	}
	if req.Operation == "status" && !idPattern.MatchString(req.InstanceID) {
		return req, errors.New("invalid instance ID")
	}
	if req.Operation == "list" && req.InstanceID != "" {
		return req, errors.New("list does not accept an instance ID")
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
	if err != nil || len(data) > maxMessageBytes {
		data = []byte(`{"protocol_version":1,"status":"error","code":"internal_error"}`)
	}
	data = append(data, '\n')
	_, _ = conn.Write(data)
}
