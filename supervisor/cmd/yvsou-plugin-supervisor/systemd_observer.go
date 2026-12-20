// SPDX-FileCopyrightText: 2024-2026 Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

//go:build linux

package main

import (
	"bytes"
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"os/exec"
	"path"
	"strconv"
	"strings"
	"time"
)

const (
	systemctlPath          = "/usr/bin/systemctl"
	pluginUnitPrefix       = "yvsou-plugin@"
	pluginUnitTemplatePath = "/etc/systemd/system/yvsou-plugin@.service"
	maxSystemdOutputBytes  = 256 * 1024
	maxObservedPluginUnits = 256
	systemdCommandTimeout  = 3 * time.Second
)

type commandRunner interface {
	Run(context.Context, string, ...string) ([]byte, error)
}

type boundedCommandRunner struct{}

type boundedBuffer struct {
	bytes.Buffer
	limit int
}

func (b *boundedBuffer) Write(p []byte) (int, error) {
	if len(p) > b.limit-b.Len() {
		return 0, errors.New("command output exceeds limit")
	}
	return b.Buffer.Write(p)
}

func (boundedCommandRunner) Run(parent context.Context, executable string, args ...string) ([]byte, error) {
	ctx, cancel := context.WithTimeout(parent, systemdCommandTimeout)
	defer cancel()

	cmd := exec.CommandContext(ctx, executable, args...)
	var stdout, stderr boundedBuffer
	stdout.limit = maxSystemdOutputBytes
	stderr.limit = 8 * 1024
	cmd.Stdout = &stdout
	cmd.Stderr = &stderr
	if err := cmd.Run(); err != nil {
		if ctx.Err() != nil {
			return nil, fmt.Errorf("systemd command timed out: %w", ctx.Err())
		}
		return nil, fmt.Errorf("systemd command failed: %w", err)
	}
	return stdout.Bytes(), nil
}

type systemdObserver struct {
	runner commandRunner
}

type listedSystemdUnit struct {
	Unit   string `json:"unit"`
	Load   string `json:"load"`
	Active string `json:"active"`
	Sub    string `json:"sub"`
}

type systemdUnitCandidate struct {
	Unit          string
	LoadState     string
	ActiveState   string
	SubState      string
	FragmentPath  string
	MainPID       int
	ControlGroup  string
	DynamicUser   bool
	NoNewPrivs    bool
	ProtectSystem string
	Hardened      bool
}

// observe returns bounded, read-only systemd observations. It deliberately
// does not infer an instance identity, heartbeat, health, or routable status.
func (o systemdObserver) observe(ctx context.Context) ([]systemdUnitCandidate, error) {
	if o.runner == nil {
		return nil, errors.New("systemd command runner is unavailable")
	}
	raw, err := o.runner.Run(ctx, systemctlPath,
		"list-units", "--all", "--type=service", "--no-legend",
		"--no-pager", "--output=json", "--full", pluginUnitPrefix+"*.service")
	if err != nil {
		return nil, err
	}
	if len(raw) > maxSystemdOutputBytes {
		return nil, errors.New("systemd unit listing exceeds output limit")
	}
	var listed []listedSystemdUnit
	if err := json.Unmarshal(raw, &listed); err != nil {
		return nil, errors.New("systemd unit listing is malformed")
	}
	if len(listed) > maxObservedPluginUnits {
		return nil, errors.New("systemd unit listing exceeds instance limit")
	}

	seen := make(map[string]struct{}, len(listed))
	candidates := make([]systemdUnitCandidate, 0, len(listed))
	for _, item := range listed {
		if !validPluginUnitName(item.Unit) {
			return nil, errors.New("systemd returned an unexpected plugin unit name")
		}
		if _, ok := seen[item.Unit]; ok {
			return nil, errors.New("systemd returned duplicate plugin units")
		}
		seen[item.Unit] = struct{}{}
		properties, err := o.showUnit(ctx, item.Unit)
		if err != nil {
			return nil, err
		}
		candidate, err := parseSystemdCandidate(item.Unit, properties)
		if err != nil {
			return nil, err
		}
		candidates = append(candidates, candidate)
	}
	return candidates, nil
}

func validPluginUnitName(unit string) bool {
	if !strings.HasPrefix(unit, pluginUnitPrefix) || !strings.HasSuffix(unit, ".service") {
		return false
	}
	instance := strings.TrimSuffix(strings.TrimPrefix(unit, pluginUnitPrefix), ".service")
	if instance == "" || len(instance) > 128 {
		return false
	}
	for _, r := range instance {
		if !((r >= 'a' && r <= 'z') || (r >= 'A' && r <= 'Z') ||
			(r >= '0' && r <= '9') || r == '.' || r == '_' || r == '-') {
			return false
		}
	}
	return true
}

func (o systemdObserver) showUnit(ctx context.Context, unit string) (map[string]string, error) {
	raw, err := o.runner.Run(ctx, systemctlPath, "show", "--no-pager",
		"--property=Id,LoadState,ActiveState,SubState,FragmentPath,MainPID,ControlGroup,DynamicUser,NoNewPrivileges,ProtectSystem",
		unit)
	if err != nil {
		return nil, err
	}
	properties := make(map[string]string, 10)
	for _, line := range strings.Split(strings.TrimSuffix(string(raw), "\n"), "\n") {
		if line == "" {
			continue
		}
		key, value, ok := strings.Cut(line, "=")
		if !ok {
			return nil, errors.New("systemd unit properties are malformed")
		}
		switch key {
		case "Id", "LoadState", "ActiveState", "SubState", "FragmentPath",
			"MainPID", "ControlGroup", "DynamicUser", "NoNewPrivileges", "ProtectSystem":
			if _, exists := properties[key]; exists {
				return nil, errors.New("systemd returned duplicate unit properties")
			}
			properties[key] = value
		}
	}
	return properties, nil
}

func parseSystemdCandidate(unit string, p map[string]string) (systemdUnitCandidate, error) {
	required := []string{"Id", "LoadState", "ActiveState", "SubState", "FragmentPath",
		"MainPID", "ControlGroup", "DynamicUser", "NoNewPrivileges", "ProtectSystem"}
	for _, key := range required {
		if _, ok := p[key]; !ok {
			return systemdUnitCandidate{}, errors.New("systemd unit observation is incomplete")
		}
	}
	if p["Id"] != unit || p["LoadState"] != "loaded" {
		return systemdUnitCandidate{}, errors.New("systemd unit identity or load state is invalid")
	}
	pid, err := strconv.Atoi(p["MainPID"])
	if err != nil || pid < 0 {
		return systemdUnitCandidate{}, errors.New("systemd main PID is invalid")
	}
	cgroup := p["ControlGroup"]
	if cgroup != "" && (!path.IsAbs(cgroup) || path.Clean(cgroup) != cgroup || strings.Contains(cgroup, "..")) {
		return systemdUnitCandidate{}, errors.New("systemd control group path is invalid")
	}
	if p["FragmentPath"] != pluginUnitTemplatePath {
		return systemdUnitCandidate{}, errors.New("plugin unit does not use the approved unit template")
	}
	dynamicUser := p["DynamicUser"] == "yes"
	noNewPrivs := p["NoNewPrivileges"] == "yes"
	hardened := dynamicUser && noNewPrivs && p["ProtectSystem"] == "strict"
	return systemdUnitCandidate{
		Unit: unit, LoadState: p["LoadState"], ActiveState: p["ActiveState"],
		SubState: p["SubState"], FragmentPath: p["FragmentPath"], MainPID: pid,
		ControlGroup: cgroup, DynamicUser: dynamicUser, NoNewPrivs: noNewPrivs,
		ProtectSystem: p["ProtectSystem"], Hardened: hardened,
	}, nil
}
