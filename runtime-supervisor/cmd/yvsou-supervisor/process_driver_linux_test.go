// SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

//go:build linux

package main

import (
	"os"
	"path/filepath"
	"testing"
)

func TestProcessDriverPreflightRequiresSystemdAndCgroupControllers(t *testing.T) {
	root := t.TempDir()
	for _, dir := range []string{"sys/fs/cgroup", "run/systemd/system", "usr/bin"} {
		if err := os.MkdirAll(filepath.Join(root, dir), 0755); err != nil { t.Fatal(err) }
	}
	if err := os.WriteFile(filepath.Join(root, "sys/fs/cgroup/cgroup.controllers"), []byte("cpu memory pids io"), 0644); err != nil { t.Fatal(err) }
	run := filepath.Join(root, "usr/bin/systemd-run")
	if err := os.WriteFile(run, []byte("test"), 0755); err != nil { t.Fatal(err) }
	got, err := inspectProcessDriver(root)
	if err != nil { t.Fatal(err) }
	if !got.PreliminaryPrerequisitesPresent || !got.SystemdAvailable || !got.CgroupV2 || !got.CPUController || !got.MemoryController || !got.PIDsController {
		t.Fatalf("expected required capabilities, got %#v", got)
	}
}

func TestProcessDriverPreflightFailsClosedWhenControllerMissing(t *testing.T) {
	root := t.TempDir()
	for _, dir := range []string{"sys/fs/cgroup", "run/systemd/system", "usr/bin"} {
		if err := os.MkdirAll(filepath.Join(root, dir), 0755); err != nil { t.Fatal(err) }
	}
	if err := os.WriteFile(filepath.Join(root, "sys/fs/cgroup/cgroup.controllers"), []byte("cpu memory"), 0644); err != nil { t.Fatal(err) }
	if err := os.WriteFile(filepath.Join(root, "usr/bin/systemd-run"), []byte("test"), 0755); err != nil { t.Fatal(err) }
	got, err := inspectProcessDriver(root)
	if err != nil { t.Fatal(err) }
	if got.PreliminaryPrerequisitesPresent || got.PIDsController {
		t.Fatalf("missing pids controller must fail closed, got %#v", got)
	}
}

func TestProcessDriverPreflightRejectsSymlinkedSystemdExecutable(t *testing.T) {
	root := t.TempDir()
	for _, dir := range []string{"sys/fs/cgroup", "run/systemd/system", "usr/bin"} {
		if err := os.MkdirAll(filepath.Join(root, dir), 0755); err != nil { t.Fatal(err) }
	}
	if err := os.WriteFile(filepath.Join(root, "sys/fs/cgroup/cgroup.controllers"), []byte("cpu memory pids"), 0644); err != nil { t.Fatal(err) }
	target := filepath.Join(root, "systemd-run-target")
	if err := os.WriteFile(target, []byte("test"), 0755); err != nil { t.Fatal(err) }
	if err := os.Symlink(target, filepath.Join(root, "usr/bin/systemd-run")); err != nil { t.Fatal(err) }
	got, err := inspectProcessDriver(root)
	if err != nil { t.Fatal(err) }
	if got.PreliminaryPrerequisitesPresent || got.SystemdAvailable {
		t.Fatalf("symlinked systemd executable must fail closed, got %#v", got)
	}
}


func TestProcessDriverPreflightRejectsSymlinkedIntermediateComponents(t *testing.T) {
	root := t.TempDir()
	target := filepath.Join(root, "real-sys")
	if err := os.MkdirAll(filepath.Join(target, "fs/cgroup"), 0755); err != nil { t.Fatal(err) }
	if err := os.WriteFile(filepath.Join(target, "fs/cgroup/cgroup.controllers"), []byte("cpu memory pids"), 0644); err != nil { t.Fatal(err) }
	if err := os.Symlink(target, filepath.Join(root, "sys")); err != nil { t.Fatal(err) }
	got, err := inspectProcessDriver(root)
	if err == nil || got.CgroupV2 || got.PreliminaryPrerequisitesPresent {
		t.Fatalf("intermediate symlink must be rejected, got %#v, err=%v", got, err)
	}
}

func TestRejectSymlinkComponentsAllowsMissingPath(t *testing.T) {
	root := t.TempDir()
	if err := rejectSymlinkComponents(filepath.Join(root, "missing", "nested", "file")); err != nil {
		t.Fatalf("missing path should be treated as unavailable, not unsafe: %v", err)
	}
}

func TestRejectSymlinkComponentsRejectsSymlinkedAncestor(t *testing.T) {
	root := t.TempDir()
	target := filepath.Join(root, "target")
	if err := os.Mkdir(target, 0755); err != nil { t.Fatal(err) }
	link := filepath.Join(root, "link")
	if err := os.Symlink(target, link); err != nil { t.Fatal(err) }
	if err := rejectSymlinkComponents(filepath.Join(link, "child")); err == nil {
		t.Fatal("expected symlinked ancestor to be rejected")
	}
}
