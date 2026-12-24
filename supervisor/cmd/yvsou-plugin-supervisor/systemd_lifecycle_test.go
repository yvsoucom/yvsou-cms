// SPDX-FileCopyrightText: 2024-2026 Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

//go:build linux

package main

import (
	"context"
	"errors"
	"reflect"
	"strings"
	"testing"
)

type fakeSystemdLifecycleRunner struct {
	executable string
	args []string
	output []byte
	err error
}

func (f *fakeSystemdLifecycleRunner) run(_ context.Context, executable string, args ...string) ([]byte, error) {
	f.executable = executable
	f.args = append([]string(nil), args...)
	return f.output, f.err
}

func TestSystemdLifecycleUsesOnlyInstanceDerivedFixedUnits(t *testing.T) {
	runner := &fakeSystemdLifecycleRunner{}
	adapter := &systemdLifecycleAdapter{runner: runner}
	if err := adapter.start(context.Background(), "instance-1"); err != nil {
		t.Fatal(err)
	}
	if runner.executable != systemctlPath || !reflect.DeepEqual(runner.args, []string{"start", "--no-block=false", "yvsou-plugin@instance-1.service"}) {
		t.Fatalf("unexpected command: %q %#v", runner.executable, runner.args)
	}
	if err := adapter.stop(context.Background(), "instance-1"); err != nil {
		t.Fatal(err)
	}
	if !reflect.DeepEqual(runner.args, []string{"stop", "--no-block=false", "yvsou-plugin@instance-1.service"}) {
		t.Fatalf("unexpected stop command: %#v", runner.args)
	}
}

func TestSystemdLifecycleRejectsInvalidIDsBeforeExecution(t *testing.T) {
	runner := &fakeSystemdLifecycleRunner{}
	adapter := &systemdLifecycleAdapter{runner: runner}
	for _, id := range []string{"", "../escape", "bad/name", "-bad"} {
		if err := adapter.start(context.Background(), id); err == nil {
			t.Errorf("expected invalid ID rejection for %q", id)
		}
	}
	if runner.executable != "" {
		t.Fatal("systemctl must not run for invalid IDs")
	}
}

func TestSystemdLifecycleRejectsNilContextAndRunnerFailure(t *testing.T) {
	adapter := &systemdLifecycleAdapter{runner: &fakeSystemdLifecycleRunner{}}
	if err := adapter.start(nil, "instance-1"); err == nil {
		t.Fatal("expected nil context rejection")
	}
	adapter.runner = &fakeSystemdLifecycleRunner{err: errors.New("systemctl failed")}
	if err := adapter.stop(context.Background(), "instance-1"); err == nil {
		t.Fatal("expected systemctl failure")
	}
}

func TestSystemdLifecycleMainPIDRequiresExactLoadedUnit(t *testing.T) {
	runner := &fakeSystemdLifecycleRunner{output: []byte("Id=yvsou-plugin@instance-1.service\nLoadState=loaded\nMainPID=1234\n")}
	adapter := &systemdLifecycleAdapter{runner: runner}
	pid, err := adapter.mainPID(context.Background(), "instance-1")
	if err != nil || pid != 1234 {
		t.Fatalf("mainPID = %d, %v", pid, err)
	}
	for _, output := range []string{
		"Id=yvsou-plugin@other.service\nLoadState=loaded\nMainPID=1234\n",
		"Id=yvsou-plugin@instance-1.service\nLoadState=not-found\nMainPID=1234\n",
		"Id=yvsou-plugin@instance-1.service\nLoadState=loaded\nMainPID=0\n",
		"Id=yvsou-plugin@instance-1.service\nLoadState=loaded\nMainPID=1234\nExtra=x\n",
		"Id=yvsou-plugin@instance-1.service\nId=yvsou-plugin@instance-1.service\nLoadState=loaded\nMainPID=1234\n",
	} {
		runner.output = []byte(output)
		if _, err := adapter.mainPID(context.Background(), "instance-1"); err == nil {
			t.Errorf("expected malformed/untrusted unit output rejection: %q", output)
		}
	}
}

func TestSystemdLifecycleMainPIDRejectsOversizedOutput(t *testing.T) {
	runner := &fakeSystemdLifecycleRunner{output: []byte(strings.Repeat("x", systemdLifecycleOutputLimit+1))}
	if _, err := (&systemdLifecycleAdapter{runner: runner}).mainPID(context.Background(), "instance-1"); err == nil {
		t.Fatal("expected oversized output rejection")
	}
}
