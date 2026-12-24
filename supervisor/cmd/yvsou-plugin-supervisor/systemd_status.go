// SPDX-FileCopyrightText: 2024-2026 Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

//go:build linux

package main

import (
	"bytes"
	"context"
	"errors"
	"fmt"
	"os/exec"
	"strings"
	"time"
)

const (
	systemctlPath            = "/usr/bin/systemctl"
	systemdUnitPrefix        = "yvsou-plugin@"
	systemdStatusTimeout     = 2 * time.Second
	systemdStatusOutputLimit = 8 * 1024
)

type systemdUnitStatus struct {
	Unit        string
	LoadState   string
	ActiveState string
	SubState    string
}

type systemdCommandRunner interface {
	run(context.Context, string, ...string) ([]byte, error)
}

type fixedSystemdCommandRunner struct{}

func (fixedSystemdCommandRunner) run(ctx context.Context, executable string, args ...string) ([]byte, error) {
	if executable != systemctlPath {
		return nil, errors.New("unexpected systemd executable")
	}
	command := exec.CommandContext(ctx, systemctlPath, args...)
	var stdout boundedOutput
	stdout.limit = systemdStatusOutputLimit
	command.Stdout = &stdout
	var stderr boundedOutput
	stderr.limit = systemdStatusOutputLimit
	command.Stderr = &stderr
	if err := command.Run(); err != nil {
		return nil, fmt.Errorf("systemctl status query failed: %w", err)
	}
	if stdout.exceeded || stderr.exceeded {
		return nil, errors.New("systemctl status output exceeded limit")
	}
	return stdout.data.Bytes(), nil
}

type boundedOutput struct {
	data     bytes.Buffer
	limit    int
	exceeded bool
}

func (b *boundedOutput) Write(p []byte) (int, error) {
	if b.data.Len()+len(p) > b.limit {
		b.exceeded = true
		return 0, errors.New("output limit exceeded")
	}
	return b.data.Write(p)
}

type systemdStatusAdapter struct {
	runner systemdCommandRunner
}

func newSystemdStatusAdapter() *systemdStatusAdapter {
	return &systemdStatusAdapter{runner: fixedSystemdCommandRunner{}}
}

// status returns only basic systemd state. It is informational and must never
// establish plugin identity, health, or routability.
func (a *systemdStatusAdapter) status(ctx context.Context, instanceID string) (systemdUnitStatus, error) {
	var result systemdUnitStatus
	if ctx == nil {
		return result, errors.New("context is required")
	}
	if !idPattern.MatchString(instanceID) {
		return result, errors.New("invalid instance ID")
	}
	if a == nil || a.runner == nil {
		return result, errors.New("systemd status adapter is unavailable")
	}
	ctx, cancel := context.WithTimeout(ctx, systemdStatusTimeout)
	defer cancel()

	unit := systemdUnitPrefix + instanceID + ".service"
	output, err := a.runner.run(ctx, systemctlPath,
		"show", "--no-pager",
		"--property=Id,LoadState,ActiveState,SubState",
		unit,
	)
	if err != nil {
		return result, err
	}
	if len(output) > systemdStatusOutputLimit {
		return result, errors.New("systemctl status output exceeded limit")
	}

	properties := make(map[string]string, 4)
	for _, line := range strings.Split(strings.TrimSpace(string(output)), "\n") {
		key, value, ok := strings.Cut(line, "=")
		if !ok || key == "" {
			return result, errors.New("malformed systemctl status output")
		}
		switch key {
		case "Id", "LoadState", "ActiveState", "SubState":
			if _, exists := properties[key]; exists {
				return result, errors.New("duplicate systemctl status property")
			}
			properties[key] = value
		default:
			return result, errors.New("unexpected systemctl status property")
		}
	}
	if len(properties) != 4 || properties["Id"] != unit ||
		properties["LoadState"] != "loaded" || properties["ActiveState"] == "" ||
		properties["SubState"] == "" {
		return result, errors.New("incomplete or unexpected systemctl status")
	}

	switch properties["ActiveState"] {
	case "active", "reloading", "inactive", "failed", "activating", "deactivating":
	default:
		return result, errors.New("unsupported systemd active state")
	}

	return systemdUnitStatus{
		Unit: unit, LoadState: properties["LoadState"],
		ActiveState: properties["ActiveState"], SubState: properties["SubState"],
	}, nil
}
