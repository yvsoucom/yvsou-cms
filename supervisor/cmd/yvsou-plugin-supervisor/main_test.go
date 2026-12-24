// SPDX-FileCopyrightText: 2024-2026 Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

//go:build linux

package main

import (
	"encoding/json"
	"io"
	"net"
	"os"
	"strconv"
	"strings"
	"testing"
	"time"
)

func TestReadRequestFrameAcceptsNewlineTerminatedRequest(t *testing.T) {
	frame, err := readRequestFrame(strings.NewReader("{\"operation\":\"list\"}\n"))
	if err != nil {
		t.Fatalf("read frame: %v", err)
	}
	if string(frame) != "{\"operation\":\"list\"}" {
		t.Fatalf("unexpected frame: %q", frame)
	}
}

func TestReadRequestFrameRejectsMissingDelimiter(t *testing.T) {
	if _, err := readRequestFrame(strings.NewReader("{\"operation\":\"list\"}")); err == nil {
		t.Fatal("expected missing newline rejection")
	}
}

func TestReadRequestFrameAcceptsMaximumFrameIncludingDelimiter(t *testing.T) {
	frame, err := readRequestFrame(strings.NewReader(strings.Repeat("x", maxMessageBytes-1) + "\n"))
	if err != nil {
		t.Fatalf("maximum valid frame rejected: %v", err)
	}
	if len(frame) != maxMessageBytes-1 {
		t.Fatalf("unexpected payload length: got %d", len(frame))
	}
}

func TestReadRequestFrameRejectsOversizedFrame(t *testing.T) {
	oversized := strings.Repeat("x", maxMessageBytes+1) + "\n"
	if _, err := readRequestFrame(strings.NewReader(oversized)); err == nil {
		t.Fatal("expected oversized frame rejection")
	}
}

func TestReadRequestFrameRejectsEmptyFrame(t *testing.T) {
	if _, err := readRequestFrame(strings.NewReader("\n")); err == nil {
		t.Fatal("expected empty frame rejection")
	}
}

func validRequest() request {
	return request{ProtocolVersion: 1, RequestID: "req-123", IdempotencyKey: "idem-123", Operation: "list"}
}

func TestDecodeRequestAllowsReadOnlyList(t *testing.T) {
	body, _ := json.Marshal(validRequest())
	if _, err := decodeRequest(body); err != nil {
		t.Fatalf("expected valid request, got %v", err)
	}
}

func TestDecodeRequestRejectsUnknownFields(t *testing.T) {
	body := []byte(`{"protocol_version":1,"request_id":"req-1","idempotency_key":"idem-1","operation":"list","exec":"id"}`)
	if _, err := decodeRequest(body); err == nil {
		t.Fatal("expected unknown field rejection")
	}
}

func TestDecodeRequestRejectsTrailingJSON(t *testing.T) {
	body := []byte(`{"protocol_version":1,"request_id":"req-1","idempotency_key":"idem-1","operation":"list"} {}`)
	if _, err := decodeRequest(body); err == nil {
		t.Fatal("expected trailing JSON rejection")
	}
}

func TestDecodeRequestRejectsDuplicateKeys(t *testing.T) {
	body := []byte(`{"protocol_version":1,"request_id":"req-1","idempotency_key":"idem-1","operation":"list","operation":"status"}`)
	if _, err := decodeRequest(body); err == nil {
		t.Fatal("expected duplicate request key rejection")
	}
}

func TestDecodeRequestRecognizesButDoesNotEnableLifecycleOperations(t *testing.T) {
	for _, operation := range []string{"start", "stop", "remove", "rotate_identity"} {
		req := validRequest()
		req.Operation = operation
		req.InstanceID = "inst-123"
		body, _ := json.Marshal(req)
		decoded, err := decodeRequest(body)
		if err != nil || decoded.Operation != operation {
			t.Fatalf("expected typed lifecycle request %q, got %+v, %v", operation, decoded, err)
		}
		resp := (&server{registry: newRuntimeRegistry()}).dispatch(decoded)
		if resp.Code != "lifecycle_disabled" {
			t.Fatalf("lifecycle operation %q unexpectedly enabled: %+v", operation, resp)
		}
	}
	req := validRequest()
	req.Operation = "prepare"
	req.Plugin = "eduplugin"
	body, _ := json.Marshal(req)
	decoded, err := decodeRequest(body)
	if err != nil {
		t.Fatalf("expected typed prepare request, got %v", err)
	}
	if resp := (&server{registry: newRuntimeRegistry()}).dispatch(decoded); resp.Code != "lifecycle_disabled" {
		t.Fatalf("prepare unexpectedly enabled: %+v", resp)
	}
	req = validRequest()
	req.Operation = "exec"
	body, _ = json.Marshal(req)
	if _, err := decodeRequest(body); err == nil {
		t.Fatal("arbitrary execution must remain an invalid operation")
	}
}

func TestDecodeRequestRejectsLifecycleArgumentsWithWrongShape(t *testing.T) {
	req := validRequest()
	req.Operation = "prepare"
	req.Plugin = "../escape"
	body, _ := json.Marshal(req)
	if _, err := decodeRequest(body); err == nil {
		t.Fatal("invalid plugin slug must be rejected")
	}
	req = validRequest()
	req.Operation = "stop"
	req.InstanceID = "inst-123"
	req.Plugin = "eduplugin"
	body, _ = json.Marshal(req)
	if _, err := decodeRequest(body); err == nil {
		t.Fatal("stop must reject unrelated plugin field")
	}
}

func TestDecodeRequestRequiresInstanceForStatus(t *testing.T) {
	req := validRequest()
	req.Operation = "status"
	body, _ := json.Marshal(req)
	if _, err := decodeRequest(body); err == nil {
		t.Fatal("expected missing instance ID rejection")
	}
}

func TestRuntimeRegistryRebuildIsAtomicAndQueryable(t *testing.T) {
	registry := newRuntimeRegistry()
	if err := registry.rebuild([]instance{{InstanceID: "inst-1", Plugin: "eduplugin", Status: "running", HeartbeatAt: time.Now().Unix()}}); err != nil {
		t.Fatalf("rebuild: %v", err)
	}
	generation, updatedAt, items := registry.snapshot()
	if generation != 1 || updatedAt <= 0 || len(items) != 1 || items[0].InstanceID != "inst-1" {
		t.Fatalf("unexpected snapshot: generation=%d updatedAt=%d items=%+v", generation, updatedAt, items)
	}
	if got, ok := registry.get("inst-1"); !ok || got.Status != "running" {
		t.Fatalf("expected running instance, got %+v, %v", got, ok)
	}
}

func TestRuntimeRegistryRejectsInvalidRebuildWithoutReplacingSnapshot(t *testing.T) {
	registry := newRuntimeRegistry()
	valid := instance{InstanceID: "inst-1", Plugin: "eduplugin", Status: "running", HeartbeatAt: 10}
	if err := registry.rebuild([]instance{valid}); err != nil {
		t.Fatal(err)
	}
	if err := registry.rebuild([]instance{{InstanceID: "bad", Plugin: "INVALID", Status: "running", HeartbeatAt: 11}}); err == nil {
		t.Fatal("expected invalid snapshot rejection")
	}
	generation, _, items := registry.snapshot()
	if generation != 1 || len(items) != 1 || items[0] != valid {
		t.Fatalf("invalid rebuild changed active snapshot: generation=%d items=%+v", generation, items)
	}
}

func TestRuntimeRegistryRejectsDuplicateIDs(t *testing.T) {
	registry := newRuntimeRegistry()
	item := instance{InstanceID: "inst-1", Plugin: "eduplugin", Status: "running", HeartbeatAt: 10}
	if err := registry.rebuild([]instance{item, item}); err == nil {
		t.Fatal("expected duplicate instance ID rejection")
	}
}

func TestSafeInstanceDoesNotExposeCredentialsOrEndpoint(t *testing.T) {
	item := instance{InstanceID: "instance-1", Plugin: "eduplugin", Status: "running", HeartbeatAt: 10}
	encoded, err := json.Marshal(safeInstance(item))
	if err != nil {
		t.Fatal(err)
	}
	for _, forbidden := range []string{"private_key", "client_key", "endpoint", "token", "password", "dsn"} {
		if strings.Contains(string(encoded), forbidden) {
			t.Fatalf("unexpected sensitive field %q", forbidden)
		}
	}
}

func TestSafeInstanceMarksExpiredRunningHeartbeatStale(t *testing.T) {
	item := instance{InstanceID: "instance-1", Plugin: "eduplugin", Status: "running", HeartbeatAt: time.Now().Add(-2 * heartbeatFreshness).Unix()}
	if got := safeInstance(item)["status"]; got != "stale" {
		t.Fatalf("expected stale status for expired heartbeat, got %v", got)
	}
}

func TestSafeInstancePreservesFreshRunningHeartbeat(t *testing.T) {
	item := instance{InstanceID: "instance-1", Plugin: "eduplugin", Status: "running", HeartbeatAt: time.Now().Unix()}
	if got := safeInstance(item)["status"]; got != "running" {
		t.Fatalf("expected running status for fresh heartbeat, got %v", got)
	}
}

func TestSafeInstanceMarksFutureHeartbeatStale(t *testing.T) {
	item := instance{InstanceID: "instance-1", Plugin: "eduplugin", Status: "starting", HeartbeatAt: time.Now().Add(2 * maxHeartbeatFutureSkew).Unix()}
	if got := safeInstance(item)["status"]; got != "stale" {
		t.Fatalf("expected stale status for implausible future heartbeat, got %v", got)
	}
}

func TestValidateAbstractSocketName(t *testing.T) {
	for _, name := range []string{"@yvsou-control", "@plugin-supervisor.v1", "@A_9-test"} {
		if err := validateAbstractSocketName(name); err != nil {
			t.Errorf("valid abstract socket name %q rejected: %v", name, err)
		}
	}
}

func TestValidateAbstractSocketNameRejectsInvalidNames(t *testing.T) {
	for _, name := range []string{"", "yvsou-control", "@", "@/path", "@bad name", "@bad\x00name", "@" + strings.Repeat("a", 108)} {
		if err := validateAbstractSocketName(name); err == nil {
			t.Errorf("expected invalid abstract socket name %q to be rejected", name)
		}
	}
}

func TestAbstractSocketAcceptsLocalConnectionAndReportsPeerCredentials(t *testing.T) {
	const socketName = "@yvsou-test-" + "peer-credentials"
	listener, err := net.Listen("unix", socketName)
	if err != nil {
		t.Fatalf("listen on abstract socket: %v", err)
	}
	defer listener.Close()

	client, err := net.Dial("unix", socketName)
	if err != nil {
		t.Fatalf("dial abstract socket: %v", err)
	}
	defer client.Close()

	serverConn, err := listener.Accept()
	if err != nil {
		t.Fatalf("accept abstract socket connection: %v", err)
	}
	defer serverConn.Close()

	uid, gid, err := peerCredentials(serverConn)
	if err != nil {
		t.Fatalf("read SO_PEERCRED: %v", err)
	}
	if uid != uint32(os.Geteuid()) || gid != uint32(os.Getegid()) {
		t.Fatalf("unexpected peer credentials: uid=%d gid=%d", uid, gid)
	}
}

func TestControlHandlerRejectsUnauthorizedAbstractSocketPeer(t *testing.T) {
	socketName := "@yvsou-test-unauthorized-" + strconv.Itoa(os.Getpid())
	listener, err := net.Listen("unix", socketName)
	if err != nil {
		t.Fatalf("listen on abstract socket: %v", err)
	}
	defer listener.Close()

	client, err := net.Dial("unix", socketName)
	if err != nil {
		t.Fatalf("dial abstract socket: %v", err)
	}
	defer client.Close()

	serverConn, err := listener.Accept()
	if err != nil {
		t.Fatalf("accept abstract socket connection: %v", err)
	}
	s := &server{
		registry:   newRuntimeRegistry(),
		allowedUID: uint32(os.Geteuid()) ^ 1,
		allowedGID: uint32(os.Getegid()),
	}
	done := make(chan struct{})
	go func() {
		s.handle(serverConn)
		close(done)
	}()
	_ = client.SetReadDeadline(time.Now().Add(time.Second))
	if _, err := client.Read(make([]byte, 1)); err != io.EOF {
		t.Fatalf("unauthorized peer should be disconnected without a response, got %v", err)
	}
	<-done
}
