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

func TestPluginSupervisorManagerRevokesPreparedIdentityWithoutStarting(t *testing.T) {
	backend := &fakeRuntimeBackend{spec: validFakeRuntimeSpec()}
	manager, err := newPluginSupervisorManager(backend)
	if err != nil {
		t.Fatal(err)
	}
	prepared, err := manager.prepare(context.Background(), "eduplugin")
	if err != nil {
		t.Fatal(err)
	}
	stopped, err := manager.stop(context.Background(), prepared.InstanceID)
	if err != nil {
		t.Fatalf("expected prepared identity cleanup to succeed: %v", err)
	}
	if backend.startCalls != 0 {
		t.Fatal("cleanup of a prepared instance must not start a process")
	}
	if backend.revokeCalls != 1 {
		t.Fatalf("expected one identity revocation, got %d", backend.revokeCalls)
	}
	if stopped.Phase != runtimeStopped || stopped.PID != 0 {
		t.Fatalf("expected stopped non-routable handle, got %+v", stopped)
	}
}

func TestPluginSupervisorManagerRetriesCleanupAfterIncompletePrepare(t *testing.T) {
	backend := &fakeRuntimeBackend{
		spec:      runtimeLaunchSpec{Endpoint: "https://127.0.0.1:9443/health"},
		revokeErr: errors.New("issuer store unavailable"),
	}
	manager, err := newPluginSupervisorManager(backend)
	if err != nil {
		t.Fatal(err)
	}
	failed, err := manager.prepare(context.Background(), "eduplugin")
	if err == nil {
		t.Fatal("expected incomplete runtime specification to fail")
	}
	if failed.InstanceID == "" || failed.Phase != runtimeFailed {
		t.Fatalf("expected retained failed cleanup handle, got %+v", failed)
	}
	if backend.revokeCalls != 1 {
		t.Fatalf("expected initial cleanup attempt, got %d", backend.revokeCalls)
	}
	backend.revokeErr = nil
	stopped, err := manager.stop(context.Background(), failed.InstanceID)
	if err != nil {
		t.Fatalf("expected cleanup retry to succeed: %v", err)
	}
	if backend.revokeCalls != 2 {
		t.Fatalf("expected cleanup retry, got %d calls", backend.revokeCalls)
	}
	if stopped.Phase != runtimeStopped || stopped.PID != 0 {
		t.Fatalf("expected stopped non-routable handle, got %+v", stopped)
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

func TestPluginSupervisorManagerRollsBackFailedHealthCheck(t *testing.T) {
	process := &fakeRuntimeProcess{pid: 4321}
	backend := &fakeRuntimeBackend{spec: validFakeRuntimeSpec(), process: process}
	manager, err := newPluginSupervisorManager(backend)
	if err != nil {
		t.Fatal(err)
	}
	manager.healthProbe = func(context.Context, runtimeHealthCandidate) error {
		return errors.New("identity mismatch")
	}
	prepared, err := manager.prepare(context.Background(), "eduplugin")
	if err != nil {
		t.Fatal(err)
	}
	if _, err := manager.start(context.Background(), prepared.InstanceID); err != nil {
		t.Fatal(err)
	}
	if _, err := manager.checkHealth(context.Background(), prepared.InstanceID); err == nil {
		t.Fatal("expected failed authenticated health check")
	}
	if !process.stopped || backend.revokeCalls != 1 {
		t.Fatalf("health failure did not roll back process and identity: stopped=%v revoke=%d", process.stopped, backend.revokeCalls)
	}
	handle, ok := manager.status(prepared.InstanceID)
	if !ok || handle.Phase != runtimeFailed || handle.PID != 0 {
		t.Fatalf("failed runtime was not left non-routable: %+v", handle)
	}
}

func TestPluginSupervisorManagerStopsProcessBeforeRevokingIdentity(t *testing.T) {
	process := &fakeRuntimeProcess{pid: 4321, stopError: errors.New("systemd stop timed out")}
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
	if _, err := manager.start(context.Background(), prepared.InstanceID); err != nil {
		t.Fatal(err)
	}
	if _, err := manager.checkHealth(context.Background(), prepared.InstanceID); err != nil {
		t.Fatal(err)
	}
	if _, err := manager.stop(context.Background(), prepared.InstanceID); err == nil {
		t.Fatal("expected process stop timeout")
	}
	if backend.revokeCalls != 0 {
		t.Fatal("identity must not be revoked while process stop is unconfirmed")
	}
	process.stopError = nil
	stopped, err := manager.stop(context.Background(), prepared.InstanceID)
	if err != nil {
		t.Fatalf("expected process stop and revocation retry to succeed: %v", err)
	}
	if backend.revokeCalls != 1 || stopped.Phase != runtimeStopped || stopped.PID != 0 {
		t.Fatalf("unexpected cleanup result: revoke=%d handle=%+v", backend.revokeCalls, stopped)
	}
}

func TestPluginSupervisorManagerRetriesFailedIdentityRevocation(t *testing.T) {
	backend := &fakeRuntimeBackend{
		spec:      validFakeRuntimeSpec(),
		startErr:  errors.New("systemd start failed"),
		revokeErr: errors.New("storage unavailable"),
	}
	manager, err := newPluginSupervisorManager(backend)
	if err != nil {
		t.Fatal(err)
	}
	prepared, err := manager.prepare(context.Background(), "eduplugin")
	if err != nil {
		t.Fatal(err)
	}
	if _, err := manager.start(context.Background(), prepared.InstanceID); err == nil {
		t.Fatal("expected start failure and failed cleanup")
	}
	if backend.revokeCalls != 1 {
		t.Fatalf("expected initial revocation attempt, got %d", backend.revokeCalls)
	}
	backend.revokeErr = nil
	if _, err := manager.stop(context.Background(), prepared.InstanceID); err != nil {
		t.Fatalf("expected cleanup retry to succeed: %v", err)
	}
	if backend.revokeCalls != 2 {
		t.Fatalf("expected revocation retry, got %d", backend.revokeCalls)
	}
	handle, ok := manager.status(prepared.InstanceID)
	if !ok || handle.Phase != runtimeStopped {
		t.Fatalf("expected stopped after cleanup retry, got %+v", handle)
	}
}

func TestPluginSupervisorManagerDoesNotRevokeAfterHealthRollbackStopFailure(t *testing.T) {
	process := &fakeRuntimeProcess{pid: 4321, stopError: errors.New("systemd stop timed out")}
	backend := &fakeRuntimeBackend{spec: validFakeRuntimeSpec(), process: process}
	manager, err := newPluginSupervisorManager(backend)
	if err != nil {
		t.Fatal(err)
	}
	manager.healthProbe = func(context.Context, runtimeHealthCandidate) error {
		return errors.New("identity mismatch")
	}
	prepared, err := manager.prepare(context.Background(), "eduplugin")
	if err != nil {
		t.Fatal(err)
	}
	if _, err := manager.start(context.Background(), prepared.InstanceID); err != nil {
		t.Fatal(err)
	}
	if _, err := manager.checkHealth(context.Background(), prepared.InstanceID); err == nil {
		t.Fatal("expected failed authenticated health check and rollback")
	}
	if backend.revokeCalls != 0 {
		t.Fatal("identity must remain valid while rollback cannot confirm process stop")
	}
	handle, ok := manager.status(prepared.InstanceID)
	if !ok || handle.Phase != runtimeFailed || handle.PID != process.pid {
		t.Fatalf("expected retained failed process handle, got %+v", handle)
	}
	process.stopError = nil
	stopped, err := manager.stop(context.Background(), prepared.InstanceID)
	if err != nil {
		t.Fatalf("expected explicit cleanup retry to succeed: %v", err)
	}
	if backend.revokeCalls != 1 || stopped.Phase != runtimeStopped || stopped.PID != 0 {
		t.Fatalf("expected stop then one identity revocation, got calls=%d handle=%+v", backend.revokeCalls, stopped)
	}
}

func TestPluginSupervisorManagerStopsPartialProcessBeforeRevokingAfterStartError(t *testing.T) {
	process := &fakeRuntimeProcess{pid: 4321, stopError: errors.New("partial process stop timed out")}
	backend := &fakeRuntimeBackend{
		spec: validFakeRuntimeSpec(), process: process,
		startErr: errors.New("systemd start returned an error after launching"),
	}
	manager, err := newPluginSupervisorManager(backend)
	if err != nil {
		t.Fatal(err)
	}
	prepared, err := manager.prepare(context.Background(), "eduplugin")
	if err != nil {
		t.Fatal(err)
	}
	if _, err := manager.start(context.Background(), prepared.InstanceID); err == nil {
		t.Fatal("expected start failure")
	}
	if backend.revokeCalls != 0 {
		t.Fatal("identity must not be revoked while a partial process may still run")
	}
	handle, ok := manager.status(prepared.InstanceID)
	if !ok || handle.Phase != runtimeFailed || handle.PID != process.pid {
		t.Fatalf("expected retained partial process handle, got %+v", handle)
	}
	process.stopError = nil
	stopped, err := manager.stop(context.Background(), prepared.InstanceID)
	if err != nil {
		t.Fatalf("expected partial process cleanup retry to succeed: %v", err)
	}
	if backend.revokeCalls != 1 || stopped.Phase != runtimeStopped || stopped.PID != 0 {
		t.Fatalf("expected process stop then identity revocation, got calls=%d handle=%+v", backend.revokeCalls, stopped)
	}
}


func TestPluginSupervisorManagerStopsInvalidPIDProcessBeforeRevokingIdentity(t *testing.T) {
	process := &fakeRuntimeProcess{pid: 0, stopError: errors.New("invalid process stop timed out")}
	backend := &fakeRuntimeBackend{spec: validFakeRuntimeSpec(), process: process}
	manager, err := newPluginSupervisorManager(backend)
	if err != nil {
		t.Fatal(err)
	}
	prepared, err := manager.prepare(context.Background(), "eduplugin")
	if err != nil {
		t.Fatal(err)
	}
	if _, err := manager.start(context.Background(), prepared.InstanceID); err == nil {
		t.Fatal("expected invalid process handle to fail")
	}
	if backend.revokeCalls != 0 {
		t.Fatal("identity must not be revoked while an invalid-handle process may still run")
	}
	handle, ok := manager.status(prepared.InstanceID)
	if !ok || handle.Phase != runtimeFailed || handle.PID != 0 {
		t.Fatalf("expected failed cleanup state for invalid process handle, got %+v", handle)
	}
	process.stopError = nil
	stopped, err := manager.stop(context.Background(), prepared.InstanceID)
	if err != nil {
		t.Fatalf("expected invalid process cleanup retry to succeed: %v", err)
	}
	if backend.revokeCalls != 1 || stopped.Phase != runtimeStopped || stopped.PID != 0 {
		t.Fatalf("expected stop then one identity revocation, got calls=%d handle=%+v", backend.revokeCalls, stopped)
	}
}
