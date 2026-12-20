// SPDX-FileCopyrightText: 2024-2026 Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

//go:build linux

package main

import (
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
	"strings"
	"syscall"
	"time"
	"unicode/utf8"
)

const (
	maxMessageBytes  = 64 * 1024
	maxRegistryBytes = 1024 * 1024
	protocolVersion  = 1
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

type registry struct {
	SchemaVersion int        `json:"schema_version"`
	GeneratedAt   int64      `json:"generated_at"`
	Instances     []instance `json:"instances"`
}

type instance struct {
	InstanceID  string `json:"instance_id"`
	Plugin      string `json:"plugin"`
	Status      string `json:"status"`
	HeartbeatAt int64  `json:"heartbeat_at"`
}

type server struct {
	registryPath string
	allowedUID   uint32
	allowedGID   uint32
}

func main() {
	socketPath := flag.String("socket", "/run/yvsou/plugin-supervisor/control.sock", "control socket path")
	registryPath := flag.String("registry", "/run/yvsou/plugin-supervisor/instances.json", "read-only runtime registry path")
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

	s := &server{registryPath: *registryPath, allowedUID: uint32(*allowedUID), allowedGID: uint32(*allowedGID)}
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
	info, err := os.Lstat(filepath.Dir(path))
	if err != nil {
		return err
	}
	if !info.IsDir() || info.Mode()&os.ModeSymlink != 0 || info.Mode().Perm()&0022 != 0 {
		return errors.New("parent must be a non-symlink directory not writable by group or others")
	}
	if st, ok := info.Sys().(*syscall.Stat_t); !ok || st.Uid != 0 {
		return errors.New("parent directory must be root-owned")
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

	body, err := io.ReadAll(io.LimitReader(conn, maxMessageBytes+1))
	if err != nil || len(body) == 0 || len(body) > maxMessageBytes || !utf8.Valid(body) {
		s.write(conn, response{Status: "error", Code: "invalid_request", Message: "request is empty, oversized, or invalid UTF-8"})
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

func (s *server) dispatch(req request) response {
	reg, err := readRegistry(s.registryPath)
	if err != nil {
		return response{ProtocolVersion: protocolVersion, Status: "error", Code: "registry_unavailable", Message: "runtime registry is unavailable or invalid"}
	}
	if req.Operation == "list" {
		items := make([]map[string]interface{}, 0, len(reg.Instances))
		for _, item := range reg.Instances {
			items = append(items, safeInstance(item))
		}
		return response{ProtocolVersion: protocolVersion, Status: "ok", Code: "ok", Data: map[string]interface{}{
			"schema_version": reg.SchemaVersion, "generated_at": reg.GeneratedAt, "instances": items,
		}}
	}
	for _, item := range reg.Instances {
		if item.InstanceID == req.InstanceID {
			return response{ProtocolVersion: protocolVersion, Status: "ok", Code: "ok", Data: safeInstance(item)}
		}
	}
	return response{ProtocolVersion: protocolVersion, Status: "error", Code: "instance_not_found", Message: "instance was not found"}
}

func openTrustedParent(path string) (int, string, error) {
	if !filepath.IsAbs(path) || filepath.Clean(path) != path || path == "/" {
		return -1, "", errors.New("path must be absolute, clean, and name a file")
	}
	parts := strings.Split(strings.TrimPrefix(path, "/"), "/")
	name := parts[len(parts)-1]
	if name == "" || name == "." || name == ".." {
		return -1, "", errors.New("invalid file name")
	}

	fd, err := syscall.Open("/", syscall.O_RDONLY|syscall.O_DIRECTORY|syscall.O_CLOEXEC, 0)
	if err != nil {
		return -1, "", err
	}
	for _, part := range parts[:len(parts)-1] {
		next, openErr := syscall.Openat(fd, part, syscall.O_RDONLY|syscall.O_DIRECTORY|syscall.O_CLOEXEC|syscall.O_NOFOLLOW, 0)
		if openErr != nil {
			_ = syscall.Close(fd)
			return -1, "", openErr
		}
		var st syscall.Stat_t
		statErr := syscall.Fstat(next, &st)
		_ = syscall.Close(fd)
		if statErr != nil {
			_ = syscall.Close(next)
			return -1, "", statErr
		}
		if st.Uid != 0 || st.Mode&0022 != 0 {
			_ = syscall.Close(next)
			return -1, "", errors.New("every parent directory must be root-owned and not group/world-writable")
		}
		fd = next
	}
	return fd, name, nil
}

func readRegistry(path string) (registry, error) {
	var reg registry
	parentFD, name, err := openTrustedParent(path)
	if err != nil {
		return reg, err
	}
	defer syscall.Close(parentFD)

	// Resolve the final component relative to the already-validated directory
	// descriptor. O_NOFOLLOW prevents a final-component symlink substitution.
	fd, err := syscall.Openat(parentFD, name, syscall.O_RDONLY|syscall.O_CLOEXEC|syscall.O_NOFOLLOW|syscall.O_NONBLOCK, 0)
	if err != nil {
		return reg, err
	}
	file := os.NewFile(uintptr(fd), path)
	defer file.Close()

	// Validate the opened inode itself; path-based checks are deliberately
	// avoided so a rename cannot redirect this read to an unchecked object.
	openedInfo, err := file.Stat()
	if err != nil {
		return reg, err
	}
	if !openedInfo.Mode().IsRegular() || openedInfo.Mode().Perm()&0022 != 0 {
		return reg, errors.New("opened registry file permissions or type are unsafe")
	}
	if st, ok := openedInfo.Sys().(*syscall.Stat_t); !ok || st.Uid != 0 {
		return reg, errors.New("opened registry must be root-owned")
	}

	data, err := io.ReadAll(io.LimitReader(file, maxRegistryBytes+1))
	if err != nil || len(data) > maxRegistryBytes {
		return reg, errors.New("registry exceeds size limit")
	}
	return decodeRegistry(data)
}

func decodeRegistry(data []byte) (registry, error) {
	var reg registry
	if !utf8.Valid(data) {
		return reg, errors.New("registry is not valid UTF-8")
	}
	if err := rejectDuplicateJSONKeys(data); err != nil {
		return reg, err
	}
	decoder := json.NewDecoder(bytes.NewReader(data))
	decoder.DisallowUnknownFields()
	if err := decoder.Decode(&reg); err != nil {
		return reg, err
	}
	if err := decoder.Decode(new(interface{})); err != io.EOF {
		return reg, errors.New("registry contains trailing JSON")
	}
	if reg.SchemaVersion != 1 || reg.GeneratedAt <= 0 || reg.Instances == nil || len(reg.Instances) > 256 {
		return reg, errors.New("registry schema is invalid")
	}
	seen := make(map[string]bool, len(reg.Instances))
	for _, item := range reg.Instances {
		if !idPattern.MatchString(item.InstanceID) || !pluginPattern.MatchString(item.Plugin) ||
			!validStatus(item.Status) || item.HeartbeatAt <= 0 || seen[item.InstanceID] {
			return reg, errors.New("registry instance is invalid")
		}
		seen[item.InstanceID] = true
	}
	return reg, nil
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
	return map[string]interface{}{
		"instance_id": item.InstanceID, "plugin": item.Plugin,
		"status": item.Status, "heartbeat_at": item.HeartbeatAt,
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
