// SPDX-FileCopyrightText: 2024-2026 Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

//go:build linux

package main

import (
	"context"
	"crypto/rand"
	"crypto/tls"
	"encoding/hex"
	"errors"
	"fmt"
	"sync"
	"time"
)

type runtimePhase string

const (
	runtimePrepared runtimePhase = "prepared"
	runtimeStarting runtimePhase = "starting"
	runtimeHealthy  runtimePhase = "healthy"
	runtimeStopping runtimePhase = "stopping"
	runtimeStopped  runtimePhase = "stopped"
	runtimeFailed   runtimePhase = "failed"
)

type runtimeLaunchSpec struct {
	Endpoint       string
	ClientIdentity tls.Certificate
	IssuerTrust    *issuerTrustSet
	Revocations    *durableRevocationStore
}

// runtimeProcess is a handle returned only by the trusted backend. Stop must
// be safe to retry because a timeout can leave the process state uncertain.
type runtimeProcess interface {
	PID() int
	Stop(context.Context) error
}

// runtimeBackend is a trusted, compiled-in host adapter. Prepare must roll
// back any resources it created before returning an error. Start may return a
// process handle together with an error if launch partially succeeded; the
// manager will stop that handle before attempting identity revocation. Revoke
// must be idempotent because the manager retries it after partial failures.
type runtimeBackend interface {
	Prepare(context.Context, string, string) (runtimeLaunchSpec, error)
	Start(context.Context, string, string, runtimeLaunchSpec) (runtimeProcess, error)
	Revoke(context.Context, string, runtimeLaunchSpec) error
}

type managedRuntime struct {
	opMu           sync.Mutex
	instanceID     string
	plugin         string
	phase          runtimePhase
	spec           runtimeLaunchSpec
	process        runtimeProcess
	processStopped bool
	cleanupPending bool
	startedAt      time.Time
}

type runtimeHandle struct {
	InstanceID string
	Plugin     string
	Phase      runtimePhase
	PID        int
	StartedAt  time.Time
}

type PluginSupervisorManager struct {
	mu          sync.Mutex
	backend     runtimeBackend
	instances   map[string]*managedRuntime
	healthProbe func(context.Context, runtimeHealthCandidate) error
	now         func() time.Time
}

func newPluginSupervisorManager(backend runtimeBackend) (*PluginSupervisorManager, error) {
	if backend == nil {
		return nil, errors.New("trusted runtime backend is required")
	}
	manager := &PluginSupervisorManager{
		backend: backend, instances: make(map[string]*managedRuntime), now: time.Now,
	}
	manager.healthProbe = manager.checkMTLSHealth
	return manager, nil
}

func (m *PluginSupervisorManager) prepare(ctx context.Context, plugin string) (runtimeHandle, error) {
	if ctx == nil || !pluginPattern.MatchString(plugin) {
		return runtimeHandle{}, errors.New("context and valid plugin slug are required")
	}
	instanceID, err := newRuntimeInstanceID()
	if err != nil {
		return runtimeHandle{}, err
	}
	spec, err := m.backend.Prepare(ctx, instanceID, plugin)
	if err != nil {
		return runtimeHandle{}, fmt.Errorf("prepare runtime instance: %w", err)
	}
	if spec.Endpoint == "" || len(spec.ClientIdentity.Certificate) == 0 ||
		spec.ClientIdentity.PrivateKey == nil || spec.IssuerTrust == nil || spec.Revocations == nil {
		revokeErr := m.backend.Revoke(ctx, instanceID, spec)
		if revokeErr != nil {
			m.mu.Lock()
			item := &managedRuntime{
				instanceID: instanceID, plugin: plugin, phase: runtimeFailed,
				spec: spec, cleanupPending: true,
			}
			m.instances[instanceID] = item
			m.mu.Unlock()
			return safeRuntimeHandle(item), fmt.Errorf("backend returned incomplete identity material; cleanup failed: %w", revokeErr)
		}
		return runtimeHandle{}, errors.New("backend returned an incomplete authenticated runtime specification")
	}
	m.mu.Lock()
	defer m.mu.Unlock()
	if _, exists := m.instances[instanceID]; exists {
		return runtimeHandle{}, errors.New("runtime instance ID collision")
	}
	item := &managedRuntime{instanceID: instanceID, plugin: plugin, phase: runtimePrepared, spec: spec}
	m.instances[instanceID] = item
	return safeRuntimeHandle(item), nil
}

func (m *PluginSupervisorManager) start(ctx context.Context, instanceID string) (runtimeHandle, error) {
	if ctx == nil {
		return runtimeHandle{}, errors.New("context is required")
	}
	m.mu.Lock()
	item, ok := m.instances[instanceID]
	m.mu.Unlock()
	if !ok {
		return runtimeHandle{}, errors.New("runtime must be prepared by this manager before start")
	}
	item.opMu.Lock()
	defer item.opMu.Unlock()

	m.mu.Lock()
	if item.phase != runtimePrepared {
		m.mu.Unlock()
		return runtimeHandle{}, errors.New("runtime is not in Prepared state")
	}
	item.phase = runtimeStarting
	plugin, spec := item.plugin, item.spec
	m.mu.Unlock()

	process, err := m.backend.Start(ctx, instanceID, plugin, spec)
	m.mu.Lock()
	defer m.mu.Unlock()
	if err != nil {
		item.phase = runtimeFailed
		item.process = process
		m.mu.Unlock()
		var stopErr error
		if process != nil {
			stopErr = process.Stop(ctx)
		}
		var revokeErr error
		if stopErr == nil {
			revokeErr = m.backend.Revoke(ctx, instanceID, spec)
		}
		m.mu.Lock()
		if process != nil && stopErr != nil {
			item.cleanupPending = true
			return runtimeHandle{}, fmt.Errorf("start runtime process: %v; partial process stop failed: %w", err, stopErr)
		}
		item.process = nil
		item.processStopped = false
		if revokeErr != nil {
			item.cleanupPending = true
			return runtimeHandle{}, fmt.Errorf("start runtime process: %v; identity cleanup failed: %w", err, revokeErr)
		}
		item.cleanupPending = false
		item.spec = runtimeLaunchSpec{}
		return runtimeHandle{}, fmt.Errorf("start runtime process: %w", err)
	}
	if process == nil || process.PID() <= 0 {
		item.process = process
		item.phase = runtimeFailed
		m.mu.Unlock()
		var stopErr error
		if process != nil {
			stopErr = process.Stop(ctx)
		}
		var revokeErr error
		if stopErr == nil {
			revokeErr = m.backend.Revoke(ctx, instanceID, spec)
		}
		m.mu.Lock()
		if process != nil && stopErr != nil {
			item.cleanupPending = true
			return runtimeHandle{}, fmt.Errorf("backend returned an invalid process handle and cleanup stop failed: %w", stopErr)
		}
		item.process = nil
		item.processStopped = false
		if revokeErr == nil {
			item.cleanupPending = false
			item.spec = runtimeLaunchSpec{}
		} else {
			item.cleanupPending = true
		}
		if revokeErr != nil {
			return runtimeHandle{}, fmt.Errorf("backend did not return a valid process handle; identity cleanup failed: %w", revokeErr)
		}
		return runtimeHandle{}, errors.New("backend did not return a supervisor-owned process handle; identity revoked")
	}
	item.process = process
	item.startedAt = m.now().UTC()
	return safeRuntimeHandle(item), nil
}

func (m *PluginSupervisorManager) checkHealth(ctx context.Context, instanceID string) (runtimeHandle, error) {
	if ctx == nil {
		return runtimeHandle{}, errors.New("context is required")
	}
	m.mu.Lock()
	item, ok := m.instances[instanceID]
	m.mu.Unlock()
	if !ok {
		return runtimeHandle{}, errors.New("runtime must be started by this manager before health checking")
	}
	item.opMu.Lock()
	defer item.opMu.Unlock()

	m.mu.Lock()
	if item.phase != runtimeStarting || item.process == nil {
		m.mu.Unlock()
		return runtimeHandle{}, errors.New("runtime must be started by this manager before health checking")
	}
	candidate := runtimeHealthCandidate{
		Observed: instance{
			InstanceID: item.instanceID, Plugin: item.plugin,
			Status: "starting", HeartbeatAt: m.now().Unix(),
		},
		Endpoint: item.spec.Endpoint, ClientIdentity: item.spec.ClientIdentity,
		IssuerTrust: item.spec.IssuerTrust, Revocations: item.spec.Revocations,
	}
	m.mu.Unlock()

	if err := m.healthProbe(ctx, candidate); err != nil {
		stopErr := item.process.Stop(ctx)
		var revokeErr error
		// Never revoke the instance identity while the process may still be
		// running. A failed stop retains both the process handle and identity
		// so an explicit stop retry can finish cleanup in the safe order.
		if stopErr == nil {
			revokeErr = m.backend.Revoke(ctx, instanceID, item.spec)
		}
		m.mu.Lock()
		item.phase = runtimeFailed
		if stopErr == nil {
			item.process = nil
			item.processStopped = false
		}
		if stopErr != nil || revokeErr != nil {
			item.cleanupPending = true
		} else {
			item.cleanupPending = false
			item.spec = runtimeLaunchSpec{}
		}
		m.mu.Unlock()
		if stopErr != nil || revokeErr != nil {
			return runtimeHandle{}, fmt.Errorf("authenticated runtime health check failed: %v; rollback stop error: %v; identity revoke error: %v", err, stopErr, revokeErr)
		}
		return runtimeHandle{}, fmt.Errorf("authenticated runtime health check failed; process stopped and identity revoked: %w", err)
	}
	m.mu.Lock()
	item.phase = runtimeHealthy
	handle := safeRuntimeHandle(item)
	m.mu.Unlock()
	return handle, nil
}

func (m *PluginSupervisorManager) checkMTLSHealth(ctx context.Context, candidate runtimeHealthCandidate) error {
	expectedServerURI := fmt.Sprintf(
		"spiffe://%s/prod/plugins/%s/instances/%s",
		candidate.IssuerTrust.trustDomain, candidate.Observed.Plugin, candidate.Observed.InstanceID,
	)
	clientTLS, err := newMTLSClientConfigWithIssuerTrustAndDurableRevocations(
		candidate.ClientIdentity, candidate.IssuerTrust, expectedServerURI, candidate.Revocations,
	)
	if err != nil {
		return fmt.Errorf("build instance-bound mTLS identity: %w", err)
	}
	return checkMTLSHealth(ctx, candidate.Endpoint, clientTLS, candidate.Observed.InstanceID)
}

func (m *PluginSupervisorManager) stop(ctx context.Context, instanceID string) (runtimeHandle, error) {
	if ctx == nil {
		return runtimeHandle{}, errors.New("context is required")
	}
	m.mu.Lock()
	item, ok := m.instances[instanceID]
	m.mu.Unlock()
	if !ok {
		return runtimeHandle{}, errors.New("runtime has no stoppable supervisor-owned process")
	}
	item.opMu.Lock()
	defer item.opMu.Unlock()

	m.mu.Lock()
	if (item.process == nil && item.phase != runtimeFailed && item.phase != runtimePrepared) ||
		(item.phase != runtimePrepared && item.phase != runtimeStarting && item.phase != runtimeHealthy && item.phase != runtimeFailed) {
		m.mu.Unlock()
		return runtimeHandle{}, errors.New("runtime has no stoppable supervisor-owned process or pending cleanup")
	}
	item.phase = runtimeStopping
	process := item.process
	processStopped := item.processStopped
	spec := item.spec
	m.mu.Unlock()

	if process != nil && !processStopped {
		if err := process.Stop(ctx); err != nil {
			m.mu.Lock()
			item.phase = runtimeFailed
			handle := safeRuntimeHandle(item)
			m.mu.Unlock()
			return handle, fmt.Errorf("stop runtime process: %w", err)
		}
		m.mu.Lock()
		item.processStopped = true
		m.mu.Unlock()
	}
	if item.cleanupPending || spec.ClientIdentity.PrivateKey != nil || len(spec.ClientIdentity.Certificate) > 0 {
		if err := m.backend.Revoke(ctx, instanceID, spec); err != nil {
			m.mu.Lock()
			item.phase = runtimeFailed
			handle := safeRuntimeHandle(item)
			m.mu.Unlock()
			return handle, fmt.Errorf("revoke runtime identity: %w", err)
		}
		item.cleanupPending = false
	}
	m.mu.Lock()
	item.phase = runtimeStopped
	item.process = nil
	item.processStopped = false
	item.spec = runtimeLaunchSpec{}
	handle := safeRuntimeHandle(item)
	m.mu.Unlock()
	return handle, nil
}

func (m *PluginSupervisorManager) status(instanceID string) (runtimeHandle, bool) {
	m.mu.Lock()
	defer m.mu.Unlock()
	item, ok := m.instances[instanceID]
	if !ok {
		return runtimeHandle{}, false
	}
	return safeRuntimeHandle(item), true
}

func safeRuntimeHandle(item *managedRuntime) runtimeHandle {
	handle := runtimeHandle{InstanceID: item.instanceID, Plugin: item.plugin, Phase: item.phase, StartedAt: item.startedAt}
	if item.process != nil && !item.processStopped {
		handle.PID = item.process.PID()
	}
	return handle
}

func newRuntimeInstanceID() (string, error) {
	var raw [16]byte
	if _, err := rand.Read(raw[:]); err != nil {
		return "", fmt.Errorf("generate immutable runtime instance ID: %w", err)
	}
	return "inst-" + hex.EncodeToString(raw[:]), nil
}
