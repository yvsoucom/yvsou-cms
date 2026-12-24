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
	"strings"
	"testing"
	"time"
)

func newBearerHealthServer(t *testing.T, reportedInstance string, expectedSecret string) (*httptest.Server, *x509.CertPool) {
	t.Helper()
	server := httptest.NewTLSServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if r.URL.Path != bearerHealthPath || r.Method != http.MethodGet {
			http.NotFound(w, r)
			return
		}
		if r.Header.Get("Authorization") != "Bearer "+expectedSecret ||
			r.Header.Get("X-Plugin-Instance-ID") != "instance-1" {
			http.Error(w, "unauthorized", http.StatusUnauthorized)
			return
		}
		w.Header().Set("Content-Type", "application/json")
		_ = json.NewEncoder(w).Encode(bearerHealthResponse{Status: "ok", InstanceID: reportedInstance})
	}))
	roots := x509.NewCertPool()
	roots.AddCert(server.Certificate())
	return server, roots
}

func TestReconcileRuntimeHealthPublishesOnlyBearerAuthenticatedRunningInstances(t *testing.T) {
	secret := strings.Repeat("S", 43)
	server, roots := newBearerHealthServer(t, "instance-1", secret)
	defer server.Close()

	registry := newRuntimeRegistry()
	candidate := runtimeHealthCandidate{
		Observed: instance{InstanceID: "instance-1", Plugin: "eduplugin", Status: "running", HeartbeatAt: time.Now().Unix()},
		Endpoint: server.URL, InstanceSecret: secret, RootCAs: roots,
	}
	if err := reconcileRuntimeHealth(context.Background(), registry, []runtimeHealthCandidate{candidate}); err != nil {
		t.Fatalf("reconcile authenticated runtime: %v", err)
	}
	_, _, items := registry.snapshot()
	if len(items) != 1 || items[0].Status != "running" || items[0].HeartbeatAt < time.Now().Add(-time.Second).Unix() {
		t.Fatalf("authenticated runtime was not published as healthy: %+v", items)
	}
}

func TestReconcileRuntimeHealthDowngradesInstanceIdentityMismatch(t *testing.T) {
	secret := strings.Repeat("S", 43)
	server, roots := newBearerHealthServer(t, "different-instance", secret)
	defer server.Close()

	registry := newRuntimeRegistry()
	candidate := runtimeHealthCandidate{
		Observed: instance{InstanceID: "instance-1", Plugin: "moneyplugin", Status: "running", HeartbeatAt: time.Now().Unix()},
		Endpoint: server.URL, InstanceSecret: secret, RootCAs: roots,
	}
	if err := reconcileRuntimeHealth(context.Background(), registry, []runtimeHealthCandidate{candidate}); err != nil {
		t.Fatalf("reconcile failed-health runtime snapshot: %v", err)
	}
	_, _, items := registry.snapshot()
	if len(items) != 1 || items[0].Status != "failed" {
		t.Fatalf("identity mismatch must not publish a healthy instance: %+v", items)
	}
}

func TestReconcileRuntimeHealthRejectsMissingInstanceSecret(t *testing.T) {
	registry := newRuntimeRegistry()
	candidate := runtimeHealthCandidate{
		Observed: instance{InstanceID: "instance-1", Plugin: "eduplugin", Status: "running", HeartbeatAt: time.Now().Unix()},
		Endpoint: "https://127.0.0.1:9443",
	}
	if err := reconcileRuntimeHealth(context.Background(), registry, []runtimeHealthCandidate{candidate}); err == nil {
		t.Fatal("running instance without a bearer secret must be rejected")
	}
	_, _, items := registry.snapshot()
	if len(items) != 0 {
		t.Fatalf("invalid candidate unexpectedly changed registry: %+v", items)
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
