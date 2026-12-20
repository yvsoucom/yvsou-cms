// SPDX-FileCopyrightText: 2024-2026 Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

//go:build linux

package main

import (
	"context"
	"errors"
	"strconv"
	"strings"
	"testing"
)

type failingCommandRunner struct{}

func (failingCommandRunner) Run(context.Context, string, ...string) ([]byte, error) {
	return nil, errors.New("simulated command failure")
}

func TestSystemdObserverFailsClosedOnCommandFailure(t *testing.T) {
	if _, err := (systemdObserver{runner: failingCommandRunner{}}).observe(context.Background()); err == nil {
		t.Fatal("expected command failure")
	}
}

func TestSystemdObserverRejectsMissingRequiredProperties(t *testing.T) {
	unit := "yvsou-plugin@instance-1.service"
	properties := strings.Replace(string(validSystemdProperties(unit)), "NoNewPrivileges=yes\n", "", 1)
	runner := &fakeCommandRunner{
		listing:    []byte(`[{"unit":"yvsou-plugin@instance-1.service"}]`),
		properties: map[string][]byte{unit: []byte(properties)},
	}
	if _, err := (systemdObserver{runner: runner}).observe(context.Background()); err == nil {
		t.Fatal("expected incomplete unit observation rejection")
	}
}

func TestObserverNeverStartsOrMutatesAUnit(t *testing.T) {
	unit := "yvsou-plugin@instance-1.service"
	runner := &fakeCommandRunner{
		listing:    []byte(`[{"unit":"yvsou-plugin@instance-1.service"}]`),
		properties: map[string][]byte{unit: validSystemdProperties(unit)},
	}
	if _, err := (systemdObserver{runner: runner}).observe(context.Background()); err != nil {
		t.Fatal(err)
	}
	for _, call := range runner.calls {
		if len(call) == 0 || (call[0] != "list-units" && call[0] != "show") {
			t.Fatalf("observer attempted a mutating or unexpected systemctl operation: %v", call)
		}
	}
}

func TestSystemdObserverRejectsMoreThanMaximumUnits(t *testing.T) {
	var names []string
	for i := 0; i <= maxObservedPluginUnits; i++ {
		names = append(names, `{"unit":"yvsou-plugin@instance-`+strconv.Itoa(i)+`.service"}`)
	}
	runner := &fakeCommandRunner{listing: []byte("[" + strings.Join(names, ",") + "]")}
	if _, err := (systemdObserver{runner: runner}).observe(context.Background()); err == nil {
		t.Fatal("expected instance count limit rejection")
	}
}

func TestSystemdObserverPropagatesCommandFailure(t *testing.T) {
	runner := &fakeCommandRunner{err: errors.New("systemctl unavailable")}
	if _, err := (systemdObserver{runner: runner}).observe(context.Background()); err == nil {
		t.Fatal("expected systemctl error propagation")
	}
}

var _ commandRunner = (*fakeCommandRunner)(nil)
var _ commandRunner = failingCommandRunner{}
