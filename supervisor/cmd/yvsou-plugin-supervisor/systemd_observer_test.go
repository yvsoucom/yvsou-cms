// SPDX-FileCopyrightText: 2024-2026 Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

//go:build linux

package main

import (
	"context"
	"errors"
	"fmt"
	"strings"
	"testing"
)

type fakeCommandRunner struct {
	listing    []byte
	properties map[string][]byte
	calls      [][]string
	err        error
}

func (f *fakeCommandRunner) Run(_ context.Context, executable string, args ...string) ([]byte, error) {
	if executable != systemctlPath {
		return nil, fmt.Errorf("unexpected executable %q", executable)
	}
	f.calls = append(f.calls, append([]string(nil), args...))
	if f.err != nil {
		return nil, f.err
	}
	if len(args) > 0 && args[0] == "list-units" {
		return f.listing, nil
	}
	if len(args) > 0 && args[0] == "show" && len(args) > 1 {
		return f.properties[args[len(args)-1]], nil
	}
	return nil, errors.New("unexpected systemctl arguments")
}

func validSystemdProperties(unit string) []byte {
	return []byte(fmt.Sprintf(
		"Id=%s\nLoadState=loaded\nActiveState=active\nSubState=running\nFragmentPath=%s\nMainPID=4321\nControlGroup=/system.slice/%s\nDynamicUser=yes\nNoNewPrivileges=yes\nProtectSystem=strict\n",
		unit, pluginUnitTemplatePath, unit,
	))
}

func TestSystemdObserverReturnsBoundedReadOnlyCandidate(t *testing.T) {
	unit := "yvsou-plugin@instance-1.service"
	runner := &fakeCommandRunner{
		listing:    []byte(fmt.Sprintf(`[{"unit":%q,"load":"loaded","active":"active","sub":"running"}]`, unit)),
		properties: map[string][]byte{unit: validSystemdProperties(unit)},
	}
	got, err := (systemdObserver{runner: runner}).observe(context.Background())
	if err != nil {
		t.Fatalf("observe: %v", err)
	}
	if len(got) != 1 {
		t.Fatalf("expected one candidate, got %d", len(got))
	}
	candidate := got[0]
	if candidate.Unit != unit || candidate.MainPID != 4321 || !candidate.Hardened {
		t.Fatalf("unexpected candidate: %+v", candidate)
	}
	if len(runner.calls) != 2 || runner.calls[0][0] != "list-units" || runner.calls[1][0] != "show" {
		t.Fatalf("unexpected systemctl calls: %+v", runner.calls)
	}
}

func TestSystemdObserverDoesNotAcceptUnitNameInjection(t *testing.T) {
	for _, unit := range []string{
		"yvsou-plugin@x;id.service",
		"yvsou-plugin@../escape.service",
		"other@instance.service",
		"yvsou-plugin@.service",
	} {
		t.Run(unit, func(t *testing.T) {
			runner := &fakeCommandRunner{
				listing:    []byte(fmt.Sprintf(`[{"unit":%q}]`, unit)),
				properties: map[string][]byte{},
			}
			if _, err := (systemdObserver{runner: runner}).observe(context.Background()); err == nil {
				t.Fatal("expected invalid unit name rejection")
			}
			if len(runner.calls) != 1 {
				t.Fatalf("observer queried invalid unit: %+v", runner.calls)
			}
		})
	}
}

func TestSystemdObserverRejectsMalformedOrOversizedListing(t *testing.T) {
	for name, listing := range map[string][]byte{
		"malformed": []byte("{"),
		"oversized": []byte("[" + strings.Repeat(" ", maxSystemdOutputBytes) + "]"),
	} {
		t.Run(name, func(t *testing.T) {
			runner := &fakeCommandRunner{listing: listing}
			if _, err := (systemdObserver{runner: runner}).observe(context.Background()); err == nil {
				t.Fatal("expected listing rejection")
			}
		})
	}
}

func TestSystemdObserverRejectsDuplicateUnits(t *testing.T) {
	unit := "yvsou-plugin@instance-1.service"
	listing := []byte(fmt.Sprintf(`[{"unit":%q},{"unit":%q}]`, unit, unit))
	runner := &fakeCommandRunner{listing: listing, properties: map[string][]byte{unit: validSystemdProperties(unit)}}
	if _, err := (systemdObserver{runner: runner}).observe(context.Background()); err == nil {
		t.Fatal("expected duplicate unit rejection")
	}
}

func TestSystemdObserverRejectsUntrustedUnitTemplate(t *testing.T) {
	unit := "yvsou-plugin@instance-1.service"
	properties := strings.Replace(string(validSystemdProperties(unit)), pluginUnitTemplatePath, "/tmp/attacker.service", 1)
	runner := &fakeCommandRunner{
		listing:    []byte(fmt.Sprintf(`[{"unit":%q}]`, unit)),
		properties: map[string][]byte{unit: []byte(properties)},
	}
	if _, err := (systemdObserver{runner: runner}).observe(context.Background()); err == nil {
		t.Fatal("expected unexpected unit template rejection")
	}
}

func TestSystemdObserverMarksWeakUnitNotHardened(t *testing.T) {
	unit := "yvsou-plugin@instance-1.service"
	properties := strings.Replace(string(validSystemdProperties(unit)), "DynamicUser=yes", "DynamicUser=no", 1)
	runner := &fakeCommandRunner{
		listing:    []byte(fmt.Sprintf(`[{"unit":%q}]`, unit)),
		properties: map[string][]byte{unit: []byte(properties)},
	}
	got, err := (systemdObserver{runner: runner}).observe(context.Background())
	if err != nil {
		t.Fatalf("observe weak unit: %v", err)
	}
	if got[0].Hardened {
		t.Fatal("weak unit must not be marked hardened")
	}
}

func TestSystemdObserverRejectsInvalidPIDAndCgroup(t *testing.T) {
	unit := "yvsou-plugin@instance-1.service"
	for name, replacement := range map[string][2]string{
		"pid":    {"MainPID=4321", "MainPID=not-a-pid"},
		"cgroup": {"ControlGroup=/system.slice/" + unit, "ControlGroup=/system.slice/../../escape"},
	} {
		t.Run(name, func(t *testing.T) {
			properties := strings.Replace(string(validSystemdProperties(unit)), replacement[0], replacement[1], 1)
			runner := &fakeCommandRunner{
				listing:    []byte(fmt.Sprintf(`[{"unit":%q}]`, unit)),
				properties: map[string][]byte{unit: []byte(properties)},
			}
			if _, err := (systemdObserver{runner: runner}).observe(context.Background()); err == nil {
				t.Fatal("expected invalid property rejection")
			}
		})
	}
}
