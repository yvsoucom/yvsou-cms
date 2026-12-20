// SPDX-FileCopyrightText: 2024-2026 Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

//go:build linux

package main

import (
	"encoding/json"
	"os"
	"path/filepath"
	"strings"
	"syscall"
	"testing"
)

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

func TestDecodeRequestRejectsLifecycleMutation(t *testing.T) {
	for _, operation := range []string{"provision", "start", "stop", "remove", "rotate_identity", "exec"} {
		req := validRequest()
		req.Operation = operation
		body, _ := json.Marshal(req)
		if _, err := decodeRequest(body); err == nil {
			t.Fatalf("operation %q must remain disabled", operation)
		}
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

func TestOpenTrustedParentResolvesFromRootDescriptor(t *testing.T) {
	fd, name, err := openTrustedParent("/etc/passwd")
	if err != nil {
		t.Fatalf("expected trusted /etc parent, got %v", err)
	}
	defer syscall.Close(fd)
	if name != "passwd" {
		t.Fatalf("unexpected basename %q", name)
	}
}

func TestReadRegistryRejectsSymlink(t *testing.T) {
	dir := t.TempDir()
	target := filepath.Join(dir, "target.json")
	link := filepath.Join(dir, "registry.json")
	if err := os.WriteFile(target, []byte(`{"schema_version":1,"generated_at":1,"instances":[]}`), 0600); err != nil {
		t.Fatal(err)
	}
	if err := os.Symlink(target, link); err != nil {
		t.Fatal(err)
	}
	if _, err := readRegistry(link); err == nil {
		t.Fatal("expected symlink rejection")
	}
}

func TestDecodeRegistryRejectsUnknownFields(t *testing.T) {
	body := []byte(`{"schema_version":1,"generated_at":1,"instances":[],"unexpected":"value"}`)
	if _, err := decodeRegistry(body); err == nil {
		t.Fatal("expected unknown registry field rejection")
	}
}

func TestDecodeRegistryRejectsTrailingJSON(t *testing.T) {
	body := []byte(`{"schema_version":1,"generated_at":1,"instances":[]} {}`)
	if _, err := decodeRegistry(body); err == nil {
		t.Fatal("expected trailing registry JSON rejection")
	}
}

func TestDecodeRegistryRejectsDuplicateNestedKeys(t *testing.T) {
	body := []byte(`{"schema_version":1,"generated_at":1,"instances":[{"instance_id":"i-1","plugin":"eduplugin","status":"running","heartbeat_at":1,"status":"failed"}]}`)
	if _, err := decodeRegistry(body); err == nil {
		t.Fatal("expected duplicate registry key rejection")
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
