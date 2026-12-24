// SPDX-FileCopyrightText: 2024-2026 Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

//go:build linux

package main

import (
	"context"
	"errors"
	"strings"
	"testing"
	"time"
)

type fakeSystemdRunner struct {
	executable string
	args       []string
	output     []byte
	err        error
}

func (f *fakeSystemdRunner) run(_ context.Context, executable string, args ...string) ([]byte, error) {
	f.executable = executable
	f.args = append([]string(nil), args...)
	return f.output, f.err
}

func TestSystemdStatusAdapterReadsOnlyBasicUnitState(t *testing.T) {
	runner := &fakeSystemdRunner{output: []byte("Id=yvsou-plugin@instance-1.service\nLoadState=loaded\nActiveState=active\nSubState=running\n")}
	adapter := &systemdStatusAdapter{runner: runner}
	status, err := adapter.status(context.Background(), "instance-1")
	if err != nil {
		t.Fatalf("status query failed: %v", err)
	}
	if status.ActiveState != "active" || status.SubState != "running" {
		t.Fatalf("unexpected status: %+v", status)
	}
	if runner.executable != systemctlPath {
		t.Fatalf("unexpected executable: %q", runner.executable)
	}
	want := []string{"show", "--no-pager", "--property=Id,LoadState,ActiveState,SubState", "yvsou-plugin@instance-1.service"}
	if strings.Join(runner.args, "|") != strings.Join(want, "|") {
		t.Fatalf("unexpected systemctl args: %#v", runner.args)
	}
}

func TestSystemdStatusAdapterRejectsNilContext(t *testing.T) {
	runner := &fakeSystemdRunner{}
	adapter := &systemdStatusAdapter{runner: runner}
	if _, err := adapter.status(nil, "instance-1"); err == nil {
		t.Fatal("expected nil context rejection")
	}
	if runner.executable != "" {
		t.Fatal("systemctl must not run without a context")
	}
}

func TestSystemdStatusAdapterRejectsInvalidInstanceID(t *testing.T) {
	runner := &fakeSystemdRunner{}
	adapter := &systemdStatusAdapter{runner: runner}
	if _, err := adapter.status(context.Background(), "../bad"); err == nil {
		t.Fatal("expected invalid instance ID rejection")
	}
	if runner.executable != "" {
		t.Fatal("systemctl must not run for invalid instance IDs")
	}
}

func TestSystemdStatusAdapterRejectsMalformedOrIncompleteOutput(t *testing.T) {
	cases := []string{
		"Id=yvsou-plugin@instance-1.service\nLoadState=loaded\nActiveState=active\n",
		"Id=yvsou-plugin@instance-1.service\nLoadState=loaded\nActiveState=active\nSubState=running\nExtra=value\n",
		"Id=yvsou-plugin@instance-1.service\nId=yvsou-plugin@instance-1.service\nLoadState=loaded\nActiveState=active\nSubState=running\n",
		"Id=yvsou-plugin@instance-1.service\nLoadState=not-found\nActiveState=inactive\nSubState=dead\n",
		"Id=yvsou-plugin@other.service\nLoadState=loaded\nActiveState=active\nSubState=running\n",
	}
	for _, output := range cases {
		runner := &fakeSystemdRunner{output: []byte(output)}
		if _, err := (&systemdStatusAdapter{runner: runner}).status(context.Background(), "instance-1"); err == nil {
			t.Errorf("expected invalid output rejection: %q", output)
		}
	}
}

func TestSystemdStatusAdapterBoundsOutput(t *testing.T) {
	runner := &fakeSystemdRunner{output: []byte(strings.Repeat("x", systemdStatusOutputLimit+1))}
	if _, err := (&systemdStatusAdapter{runner: runner}).status(context.Background(), "instance-1"); err == nil {
		t.Fatal("expected oversized output rejection")
	}
}

func TestSystemdStatusAdapterPropagatesCommandFailure(t *testing.T) {
	runner := &fakeSystemdRunner{err: errors.New("systemctl failed")}
	if _, err := (&systemdStatusAdapter{runner: runner}).status(context.Background(), "instance-1"); err == nil {
		t.Fatal("expected command failure")
	}
}

func TestSystemdStatusAdapterUsesShortTimeout(t *testing.T) {
	runner := &fakeSystemdRunner{output: []byte("Id=yvsou-plugin@instance-1.service\nLoadState=loaded\nActiveState=inactive\nSubState=dead\n")}
	start := time.Now()
	if _, err := (&systemdStatusAdapter{runner: runner}).status(context.Background(), "instance-1"); err != nil {
		t.Fatal(err)
	}
	if time.Since(start) > time.Second {
		t.Fatal("status adapter exceeded expected local execution bound")
	}
}
