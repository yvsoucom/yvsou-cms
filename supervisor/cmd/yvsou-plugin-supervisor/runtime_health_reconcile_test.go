// SPDX-FileCopyrightText: 2024-2026 Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

//go:build linux

package main

import (
	"context"
	"crypto/x509"
	"encoding/json"
	"net/http"
	"net/http/httptest"
	"path/filepath"
	"testing"
	"time"
)

func TestReconcileRuntimeHealthPublishesOnlyAuthenticatedRunningInstances(t *testing.T) {
	ca, caKey, _ := testMTLSAuthority(t)
	trust, err := newIssuerTrustSet("yvsou.test", ca, caKey)
	if err != nil {
		t.Fatal(err)
	}
	now := time.Now().UTC()
	trust.now = func() time.Time { return now }

	const coreURI = "spiffe://yvsou.test/prod/core/core-prod-01"
	const pluginURI = "spiffe://yvsou.test/prod/plugins/eduplugin/instances/instance-1"
	coreIdentity := testMTLSLeaf(t, ca, caKey, coreURI, x509.ExtKeyUsageClientAuth, false)
	pluginIdentity := testMTLSLeaf(t, ca, caKey, pluginURI, x509.ExtKeyUsageServerAuth, false)
	revocations, err := loadDurableRevocationStore(filepath.Join(t.TempDir(), "pki"), uint32(testEffectiveUID()), now)
	if err != nil {
		t.Fatal(err)
	}
	clientTLS, err := newMTLSClientConfigWithIssuerTrustAndDurableRevocations(coreIdentity, trust, pluginURI, revocations)
	if err != nil {
		t.Fatal(err)
	}
	serverTLS, err := newMTLSServerConfigWithIssuerTrustAndDurableRevocations(pluginIdentity, trust, coreURI, revocations)
	if err != nil {
		t.Fatal(err)
	}

	server := httptest.NewUnstartedServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if r.URL.Path != mtlsHealthPath || r.Method != http.MethodGet {
			http.NotFound(w, r)
			return
		}
		w.Header().Set("Content-Type", "application/json")
		_ = json.NewEncoder(w).Encode(mtlsHealthResponse{Status: mtlsHealthStatusGood, InstanceID: "instance-1"})
	}))
	server.TLS = serverTLS
	server.StartTLS()
	defer server.Close()

	registry := newRuntimeRegistry()
	candidate := runtimeHealthCandidate{
		Observed: instance{InstanceID: "instance-1", Plugin: "eduplugin", Status: "running", HeartbeatAt: now.Unix()},
		Endpoint: server.URL, ClientTLS: clientTLS,
	}
	if err := reconcileRuntimeHealth(context.Background(), registry, []runtimeHealthCandidate{candidate}); err != nil {
		t.Fatalf("reconcile authenticated runtime: %v", err)
	}
	_, _, items := registry.snapshot()
	if len(items) != 1 || items[0].Status != "running" || items[0].HeartbeatAt < now.Unix() {
		t.Fatalf("authenticated runtime was not published as healthy: %+v", items)
	}
}

func TestReconcileRuntimeHealthDowngradesIdentityMismatch(t *testing.T) {
	ca, caKey, _ := testMTLSAuthority(t)
	trust, err := newIssuerTrustSet("yvsou.test", ca, caKey)
	if err != nil {
		t.Fatal(err)
	}
	now := time.Now().UTC()
	trust.now = func() time.Time { return now }

	const coreURI = "spiffe://yvsou.test/prod/core/core-prod-01"
	const pluginURI = "spiffe://yvsou.test/prod/plugins/eduplugin/instances/instance-1"
	coreIdentity := testMTLSLeaf(t, ca, caKey, coreURI, x509.ExtKeyUsageClientAuth, false)
	pluginIdentity := testMTLSLeaf(t, ca, caKey, pluginURI, x509.ExtKeyUsageServerAuth, false)
	revocations, err := loadDurableRevocationStore(filepath.Join(t.TempDir(), "pki"), uint32(testEffectiveUID()), now)
	if err != nil {
		t.Fatal(err)
	}
	clientTLS, err := newMTLSClientConfigWithIssuerTrustAndDurableRevocations(coreIdentity, trust, pluginURI, revocations)
	if err != nil {
		t.Fatal(err)
	}
	serverTLS, err := newMTLSServerConfigWithIssuerTrustAndDurableRevocations(pluginIdentity, trust, coreURI, revocations)
	if err != nil {
		t.Fatal(err)
	}

	server := httptest.NewUnstartedServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		w.Header().Set("Content-Type", "application/json")
		_ = json.NewEncoder(w).Encode(mtlsHealthResponse{Status: mtlsHealthStatusGood, InstanceID: "different-instance"})
	}))
	server.TLS = serverTLS
	server.StartTLS()
	defer server.Close()

	registry := newRuntimeRegistry()
	candidate := runtimeHealthCandidate{
		Observed: instance{InstanceID: "instance-1", Plugin: "eduplugin", Status: "running", HeartbeatAt: now.Unix()},
		Endpoint: server.URL, ClientTLS: clientTLS,
	}
	if err := reconcileRuntimeHealth(context.Background(), registry, []runtimeHealthCandidate{candidate}); err != nil {
		t.Fatalf("reconcile failed-health runtime snapshot: %v", err)
	}
	_, _, items := registry.snapshot()
	if len(items) != 1 || items[0].Status != "failed" {
		t.Fatalf("identity mismatch must not publish a healthy instance: %+v", items)
	}
}

func TestReconcileRuntimeHealthCancellationPreservesPreviousSnapshot(t *testing.T) {
	registry := newRuntimeRegistry()
	previous := instance{InstanceID: "previous-1", Plugin: "eduplugin", Status: "stopped", HeartbeatAt: time.Now().Unix()}
	if err := registry.rebuild([]instance{previous}); err != nil {
		t.Fatal(err)
	}
	ctx, cancel := context.WithCancel(context.Background())
	cancel()
	candidate := runtimeHealthCandidate{
		Observed: instance{InstanceID: "instance-1", Plugin: "eduplugin", Status: "running", HeartbeatAt: time.Now().Unix()},
	}
	if err := reconcileRuntimeHealth(ctx, registry, []runtimeHealthCandidate{candidate}); err == nil {
		t.Fatal("cancelled reconciliation should fail")
	}
	generation, _, items := registry.snapshot()
	if generation != 1 || len(items) != 1 || items[0] != previous {
		t.Fatalf("cancelled reconciliation changed registry: generation=%d items=%+v", generation, items)
	}
}
