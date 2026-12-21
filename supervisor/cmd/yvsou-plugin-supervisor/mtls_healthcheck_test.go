// SPDX-FileCopyrightText: 2024-2026 Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

//go:build linux

package main

import (
	"context"
	"crypto/tls"
	"crypto/x509"
	"encoding/json"
	"net/http"
	"net/http/httptest"
	"path/filepath"
	"testing"
	"time"
)

func TestCheckMTLSHealthAuthenticatesExpectedInstance(t *testing.T) {
	ca, caKey, _ := testMTLSAuthority(t)
	trust, err := newIssuerTrustSet("yvsou.test", ca, caKey)
	if err != nil {
		t.Fatal(err)
	}
	now := time.Now().UTC()
	trust.now = func() time.Time { return now }

	const clientURI = "spiffe://yvsou.test/prod/core/core-prod-01"
	const serverURI = "spiffe://yvsou.test/prod/plugins/eduplugin/instances/instance-1"
	clientIdentity := testMTLSLeaf(t, ca, caKey, clientURI, x509.ExtKeyUsageClientAuth, false)
	serverIdentity := testMTLSLeaf(t, ca, caKey, serverURI, x509.ExtKeyUsageServerAuth, false)
	revocations, err := loadDurableRevocationStore(filepath.Join(t.TempDir(), "pki"), uint32(testEffectiveUID()), now)
	if err != nil {
		t.Fatal(err)
	}
	clientTLS, err := newMTLSClientConfigWithIssuerTrustAndDurableRevocations(clientIdentity, trust, serverURI, revocations)
	if err != nil {
		t.Fatal(err)
	}
	serverTLS, err := newMTLSServerConfigWithIssuerTrustAndDurableRevocations(serverIdentity, trust, clientURI, revocations)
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

	if err := checkMTLSHealth(context.Background(), server.URL, clientTLS, "instance-1"); err != nil {
		t.Fatalf("valid authenticated health check failed: %v", err)
	}
	if err := checkMTLSHealth(context.Background(), server.URL, clientTLS, "another-instance"); err == nil {
		t.Fatal("health response for a different instance was accepted")
	}
}

func TestCheckMTLSHealthRejectsUnverifiedConfigAndInvalidEndpoint(t *testing.T) {
	validTLS := &tls.Config{
		MinVersion:       tls.VersionTLS13,
		Certificates:     []tls.Certificate{{Certificate: [][]byte{{1}}, PrivateKey: struct{}{}}},
		VerifyConnection: func(tls.ConnectionState) error { return nil },
	}
	if err := checkMTLSHealth(context.Background(), "http://127.0.0.1:1234", validTLS, "instance-1"); err == nil {
		t.Fatal("plaintext health endpoint was accepted")
	}
	if err := checkMTLSHealth(context.Background(), "https://example.test/path", validTLS, "instance-1"); err == nil {
		t.Fatal("health endpoint with a path was accepted")
	}
	if err := checkMTLSHealth(context.Background(), "https://example.test", &tls.Config{MinVersion: tls.VersionTLS13}, "instance-1"); err == nil {
		t.Fatal("TLS config without a client identity and verifier was accepted")
	}
	if err := checkMTLSHealth(context.Background(), "https://example.test", validTLS, "../instance"); err == nil {
		t.Fatal("invalid expected instance ID was accepted")
	}
}
