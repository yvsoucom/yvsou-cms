// SPDX-FileCopyrightText: 2024-2026 Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

//go:build linux

package main

import (
	"context"
	"crypto/ecdsa"
	"crypto/tls"
	"errors"
	"testing"
)

type fakeRuntimeProcess struct {
	pid       int
	stopError error
	stopped   bool
}

func (p *fakeRuntimeProcess) PID() int { return p.pid }
func (p *fakeRuntimeProcess) Stop(context.Context) error {
	p.stopped = true
	return p.stopError
}

type fakeRuntimeBackend struct {
	spec        runtimeLaunchSpec
	process     runtimeProcess
	prepareErr  error
	startErr    error
	startCalls  int
	revokeCalls int
	revokeErr   error
}

func (b *fakeRuntimeBackend) Prepare(context.Context, string, string) (runtimeLaunchSpec, error) {
	return b.spec, b.prepareErr
}
func (b *fakeRuntimeBackend) Start(context.Context, string, string, runtimeLaunchSpec) (runtimeProcess, error) {
	b.startCalls++
	return b.process, b.startErr
}
func (b *fakeRuntimeBackend) Revoke(context.Context, string, runtimeLaunchSpec) error {
	b.revokeCalls++
	return b.revokeErr
}

func validFakeRuntimeSpec() runtimeLaunchSpec {
	return runtimeLaunchSpec{
		Endpoint:       "https://127.0.0.1:9443/health",
		ClientIdentity: tlsCertificateForTest(),
		IssuerTrust:    &issuerTrustSet{},
		Revocations:    &durableRevocationStore{},
	}
}

func tlsCertificateForTest() tls.Certificate {
	return tls.Certificate{Certificate: [][]byte{{1}}, PrivateKey: &ecdsa.PrivateKey{}}
}

func TestPluginSupervisorManagerOwnsHandleAndSeparatesHealthyFromActive(t *testing.T) {
	process := &fakeRuntimeProcess{pid: 4321}
	backend := &fakeRuntimeBackend{spec: validFakeRuntimeSpec(), process: process}
	manager, err := newPluginSupervisorManager(backend)
	if err != nil {
		t.Fatal(err)
	}
	manager.healthProbe = func(context.Context, runtimeHealthCandidate) error { return nil }

	prepared, err := manager.prepare(context.Background(), "eduplugin")
	if err != nil {
		t.Fatal(err)
	}
	if prepared.InstanceID == "" || prepared.Phase != runtimePrepared || prepared.PID != 0 {
		t.Fatalf("unexpected prepared handle: %+v", prepared)
	}
	if _, err := manager.checkHealth(context.Background(), prepared.InstanceID); err == nil {
		t.Fatal("health check must not skip the start phase")
	}
	started, err := manager.start(context.Background(), prepared.InstanceID)
	if err != nil {
		t.Fatal(err)
	}
	if started.Phase != runtimeStarting || started.PID != process.pid {
		t.Fatalf("unexpected started handle: %+v", started)
	}
	healthy, err := manager.checkHealth(context.Background(), prepared.InstanceID)
	if err != nil {
		t.Fatal(err)
	}
	if healthy.Phase != runtimeHealthy {
		t.Fatalf("expected Healthy, got %+v", healthy)
	}
	if _, ok := manager.status(prepared.InstanceID); !ok {
		t.Fatal("manager lost its own runtime handle")
	}
	if _, err := manager.stop(context.Background(), prepared.InstanceID); err != nil {
		t.Fatal(err)
	}
	if !process.stopped {
		t.Fatal("expected supervisor-owned process to be stopped")
	}
	if backend.revokeCalls != 1 {
		t.Fatalf("expected instance identity revocation, got %d calls", backend.revokeCalls)
	}
}

func TestPluginSupervisorManagerRejectsIncompleteBackendIdentity(t *testing.T) {
	manager, err := newPluginSupervisorManager(&fakeRuntimeBackend{})
	if err != nil {
		t.Fatal(err)
	}
	if _, err := manager.prepare(context.Background(), "eduplugin"); err == nil {
		t.Fatal("expected incomplete runtime identity to fail closed")
	}
}

func TestPluginSupervisorManagerDoesNotStartAfterPrepareFailure(t *testing.T) {
	backend := &fakeRuntimeBackend{prepareErr: errors.New("provisioning unavailable")}
	manager, err := newPluginSupervisorManager(backend)
	if err != nil {
		t.Fatal(err)
	}
	if _, err := manager.prepare(context.Background(), "eduplugin"); err == nil {
		t.Fatal("expected prepare failure")
	}
	if backend.startCalls != 0 {
		t.Fatal("start must not run after prepare failure")
	}
}

func TestPluginSupervisorManagerRejectsUntrustedInstanceIDs(t *testing.T) {
	manager, err := newPluginSupervisorManager(&fakeRuntimeBackend{spec: validFakeRuntimeSpec()})
	if err != nil {
		t.Fatal(err)
	}
	if _, err := manager.start(context.Background(), "caller-chosen-id"); err == nil {
		t.Fatal("caller-supplied ID must not create a runtime handle")
	}
}
