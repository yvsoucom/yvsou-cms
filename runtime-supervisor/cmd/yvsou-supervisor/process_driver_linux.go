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
	Ready            bool
}

// inspectProcessDriver is a read-only preflight. It does not launch a process,
// create a unit, modify cgroups, or claim that a sandbox has been applied.
func inspectProcessDriver(root string) (processDriverCapabilities, error) {
	var result processDriverCapabilities
	if !filepath.IsAbs(root) || filepath.Clean(root) != root {
		return result, errors.New("host root must be a clean absolute path")
	}
	controllersPath := filepath.Join(root, "sys/fs/cgroup/cgroup.controllers")
	if info, err := os.Lstat(controllersPath); err == nil && info.Mode().IsRegular() && info.Mode()&os.ModeSymlink == 0 {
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
	}
	systemdDir := filepath.Join(root, "run/systemd/system")
	if info, err := os.Lstat(systemdDir); err == nil && info.IsDir() && info.Mode()&os.ModeSymlink == 0 {
		for _, candidate := range []string{
			filepath.Join(root, "usr/bin/systemd-run"),
			filepath.Join(root, "bin/systemd-run"),
		} {
			info, err := os.Lstat(candidate)
			if err == nil && info.Mode().IsRegular() && info.Mode()&os.ModeSymlink == 0 && info.Mode().Perm()&0111 != 0 {
				result.SystemdAvailable = true
				break
			}
		}
	}
	result.Ready = result.SystemdAvailable && result.CgroupV2 &&
		result.CPUController && result.MemoryController && result.PIDsController
	return result, nil
}
