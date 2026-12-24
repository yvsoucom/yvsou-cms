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
	systemdLifecycleTimeout = 10 * time.Second
	systemdLifecycleOutputLimit = 8 * 1024
)

type systemdLifecycleRunner interface {
	run(context.Context, string, ...string) ([]byte, error)
}

type fixedSystemdLifecycleRunner struct{}

func (fixedSystemdLifecycleRunner) run(ctx context.Context, executable string, args ...string) ([]byte, error) {
	if executable != systemctlPath {
		return nil, errors.New("unexpected systemd executable")
	}
	command := exec.CommandContext(ctx, systemctlPath, args...)
	var stdout boundedOutput
	stdout.limit = systemdLifecycleOutputLimit
	command.Stdout = &stdout
	var stderr boundedOutput
	stderr.limit = systemdLifecycleOutputLimit
	command.Stderr = &stderr
	if err := command.Run(); err != nil {
		return nil, fmt.Errorf("fixed systemd operation failed: %w", err)
	}
	if stdout.exceeded || stderr.exceeded {
		return nil, errors.New("systemd lifecycle output exceeded limit")
	}
	return stdout.data.Bytes(), nil
}

// systemdLifecycleAdapter controls only the unit derived from a validated,
// immutable Supervisor instance ID. It never enables units, accepts unit
// names, reads package directives, or invokes a shell.
type systemdLifecycleAdapter struct {
	runner systemdLifecycleRunner
}

func newSystemdLifecycleAdapter() *systemdLifecycleAdapter {
	return &systemdLifecycleAdapter{runner: fixedSystemdLifecycleRunner{}}
}

func (a *systemdLifecycleAdapter) start(ctx context.Context, instanceID string) error {
	return a.runUnitAction(ctx, instanceID, "start")
}

func (a *systemdLifecycleAdapter) stop(ctx context.Context, instanceID string) error {
	return a.runUnitAction(ctx, instanceID, "stop")
}

func (a *systemdLifecycleAdapter) runUnitAction(ctx context.Context, instanceID, action string) error {
	if ctx == nil {
		return errors.New("context is required")
	}
	if !idPattern.MatchString(instanceID) {
		return errors.New("invalid instance ID")
	}
	if action != "start" && action != "stop" {
		return errors.New("unsupported systemd lifecycle action")
	}
	if a == nil || a.runner == nil {
		return errors.New("systemd lifecycle adapter is unavailable")
	}
	bounded, cancel := context.WithTimeout(ctx, systemdLifecycleTimeout)
	defer cancel()
	unit := systemdUnitPrefix + instanceID + ".service"
	_, err := a.runner.run(bounded, systemctlPath, action, "--no-block=false", unit)
	return err
}

// mainPID returns a PID only as an internal process-control handle. It is not
// proof of plugin identity, readiness, or permission to publish a registry row.
func (a *systemdLifecycleAdapter) mainPID(ctx context.Context, instanceID string) (int, error) {
	if ctx == nil {
		return 0, errors.New("context is required")
	}
	if !idPattern.MatchString(instanceID) {
		return 0, errors.New("invalid instance ID")
	}
	if a == nil || a.runner == nil {
		return 0, errors.New("systemd lifecycle adapter is unavailable")
	}
	bounded, cancel := context.WithTimeout(ctx, systemdStatusTimeout)
	defer cancel()
	unit := systemdUnitPrefix + instanceID + ".service"
	output, err := a.runner.run(bounded, systemctlPath, "show", "--no-pager", "--property=Id,LoadState,MainPID", unit)
	if err != nil {
		return 0, err
	}
	if len(output) > systemdLifecycleOutputLimit {
		return 0, errors.New("systemd lifecycle output exceeded limit")
	}
	values := make(map[string]string, 3)
	for _, line := range strings.Split(strings.TrimSpace(string(output)), "\n") {
		key, value, ok := strings.Cut(line, "=")
		if !ok || key == "" {
			return 0, errors.New("malformed systemd lifecycle output")
		}
		switch key {
		case "Id", "LoadState", "MainPID":
			if _, exists := values[key]; exists {
				return 0, errors.New("duplicate systemd lifecycle property")
			}
			values[key] = value
		default:
			return 0, errors.New("unexpected systemd lifecycle property")
		}
	}
	if len(values) != 3 || values["Id"] != unit || values["LoadState"] != "loaded" {
		return 0, errors.New("unexpected or incomplete systemd unit identity")
	}
	var pid int
	if _, err := fmt.Sscanf(values["MainPID"], "%d", &pid); err != nil || pid <= 0 {
		return 0, errors.New("systemd unit has no running main process")
	}
	return pid, nil
}

// Keep bytes imported here to make bounded command output explicit at this
// security boundary; the shared boundedOutput owns the actual buffer.
var _ = bytes.MinRead
