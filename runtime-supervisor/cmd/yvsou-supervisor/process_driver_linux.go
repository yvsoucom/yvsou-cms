// SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

//go:build linux

package main

import (
	"errors"
	"os"
	"path/filepath"
	"strings"
)

type processDriverCapabilities struct {
	SystemdAvailable bool
	CgroupV2         bool
	CPUController    bool
	MemoryController bool
	PIDsController   bool
	PreliminaryPrerequisitesPresent bool
}

// rejectSymlinkComponents checks every existing component, not just the leaf.
// A missing component is left to the caller's ordinary availability check.
func rejectSymlinkComponents(path string) error {
	if !filepath.IsAbs(path) || filepath.Clean(path) != path {
		return errors.New("path must be clean and absolute")
	}
	current := string(filepath.Separator)
	parts := strings.Split(strings.TrimPrefix(path, current), current)
	for i, part := range parts {
		if part == "" {
			continue
		}
		current = filepath.Join(current, part)
		info, err := os.Lstat(current)
		if os.IsNotExist(err) {
			return nil
		}
		if err != nil {
			return err
		}
		if info.Mode()&os.ModeSymlink != 0 {
			return errors.New("path traverses a symbolic link")
		}
		if i < len(parts)-1 && !info.IsDir() {
			return errors.New("non-directory path component")
		}
	}
	return nil
}

// inspectProcessDriver is a read-only preflight. It does not launch a process,
// create a unit, modify cgroups, or claim that a sandbox has been applied.
func inspectProcessDriver(root string) (processDriverCapabilities, error) {
	var result processDriverCapabilities
	if !filepath.IsAbs(root) || filepath.Clean(root) != root {
		return result, errors.New("host root must be a clean absolute path")
	}
	controllersPath := filepath.Join(root, "sys/fs/cgroup/cgroup.controllers")
	if err := rejectSymlinkComponents(controllersPath); err != nil {
		return result, err
	}
	if info, err := os.Lstat(controllersPath); err == nil && info.Mode().IsRegular() {
		raw, readErr := os.ReadFile(controllersPath)
		if readErr != nil {
			return result, readErr
		}
		controllers := make(map[string]bool)
		for _, item := range strings.Fields(string(raw)) {
			controllers[item] = true
		}
		result.CgroupV2 = true
		result.CPUController = controllers["cpu"]
		result.MemoryController = controllers["memory"]
		result.PIDsController = controllers["pids"]
	} else if err != nil && !os.IsNotExist(err) {
		return result, err
	}
	systemdDir := filepath.Join(root, "run/systemd/system")
	if err := rejectSymlinkComponents(systemdDir); err != nil {
		return result, err
	}
	if info, err := os.Lstat(systemdDir); err == nil && info.IsDir() {
		for _, candidate := range []string{
			filepath.Join(root, "usr/bin/systemd-run"),
			filepath.Join(root, "bin/systemd-run"),
		} {
			if err := rejectSymlinkComponents(candidate); err != nil {
				return result, err
			}
			info, err := os.Lstat(candidate)
			if err == nil && info.Mode().IsRegular() && info.Mode().Perm()&0111 != 0 {
				result.SystemdAvailable = true
				break
			}
			if err != nil && !os.IsNotExist(err) {
				return result, err
			}
		}
	} else if err != nil && !os.IsNotExist(err) {
		return result, err
	}
	// This field reports only static prerequisite observations. It is not runtime readiness.
	result.PreliminaryPrerequisitesPresent = result.SystemdAvailable && result.CgroupV2 &&
		result.CPUController && result.MemoryController && result.PIDsController
	return result, nil
}
