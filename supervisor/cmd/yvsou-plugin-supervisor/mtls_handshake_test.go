// SPDX-FileCopyrightText: 2024-2026 Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

//go:build linux

package main

import (
	"crypto/ecdsa"
	"crypto/tls"
	"crypto/x509"
	"net"
	"os"
	"path/filepath"
	"testing"
	"time"
)

// runMTLSHandshake exercises the actual TLS record/handshake path rather than
// invoking VerifyConnection directly. Both sides handshake concurrently over
// an in-memory connection so failures are deterministic and require no socket.
func runMTLSHandshake(clientConfig, serverConfig *tls.Config) (error, error) {
	clientConn, serverConn := net.Pipe()
	client := tls.Client(clientConn, clientConfig)
	server := tls.Server(serverConn, serverConfig)
	defer client.Close()
	defer server.Close()

	clientResult := make(chan error, 1)
	serverResult := make(chan error, 1)
	go func() { clientResult <- client.Handshake() }()
	go func() { serverResult <- server.Handshake() }()
	return <-clientResult, <-serverResult
}

func TestMTLSHandshakeAuthenticatesBothDirections(t *testing.T) {
	ca, caKey, _ := testMTLSAuthority(t)
	trust, err := newIssuerTrustSet("yvsou.test", ca, caKey)
	if err != nil {
		t.Fatal(err)
	}
	now := time.Now().UTC()
	trust.now = func() time.Time { return now }

	const clientURI = "spiffe://yvsou.test/prod/core/core-prod-01"
	const serverURI = "spiffe://yvsou.test/prod/plugins/eduplugin/instances/instance-1"
	clientIdentity := testMTLSLeaf(t, ca, caKey.(*ecdsa.PrivateKey), clientURI, x509.ExtKeyUsageClientAuth, false)
	serverIdentity := testMTLSLeaf(t, ca, caKey.(*ecdsa.PrivateKey), serverURI, x509.ExtKeyUsageServerAuth, false)
	revocations, err := loadDurableRevocationStore(filepath.Join(t.TempDir(), "pki"), uint32(testEffectiveUID()), now)
	if err != nil {
		t.Fatal(err)
	}

	clientConfig, err := newMTLSClientConfigWithIssuerTrustAndDurableRevocations(clientIdentity, trust, serverURI, revocations)
	if err != nil {
		t.Fatal(err)
	}
	serverConfig, err := newMTLSServerConfigWithIssuerTrustAndDurableRevocations(serverIdentity, trust, clientURI, revocations)
	if err != nil {
		t.Fatal(err)
	}
	clientErr, serverErr := runMTLSHandshake(clientConfig, serverConfig)
	if clientErr != nil || serverErr != nil {
		t.Fatalf("valid bidirectional mTLS handshake failed: client=%v server=%v", clientErr, serverErr)
	}

	// The same configured transport must reject a peer presenting a different
	// instance identity, even though its certificate chains to the trusted CA.
	wrongServerIdentity := testMTLSLeaf(t, ca, caKey.(*ecdsa.PrivateKey),
		"spiffe://yvsou.test/prod/plugins/eduplugin/instances/other",
		x509.ExtKeyUsageServerAuth, false)
	wrongServerConfig, err := newMTLSServerConfigWithIssuerTrustAndDurableRevocations(wrongServerIdentity, trust, clientURI, revocations)
	if err != nil {
		t.Fatal(err)
	}
	clientErr, _ = runMTLSHandshake(clientConfig, wrongServerConfig)
	if clientErr == nil {
		t.Fatal("client accepted a trusted certificate with the wrong server instance URI")
	}

	wrongClientIdentity := testMTLSLeaf(t, ca, caKey.(*ecdsa.PrivateKey),
		"spiffe://yvsou.test/prod/core/another-core",
		x509.ExtKeyUsageClientAuth, false)
	wrongClientConfig, err := newMTLSClientConfigWithIssuerTrustAndDurableRevocations(wrongClientIdentity, trust, serverURI, revocations)
	if err != nil {
		t.Fatal(err)
	}
	_, serverErr = runMTLSHandshake(wrongClientConfig, serverConfig)
	if serverErr == nil {
		t.Fatal("server accepted a trusted certificate with the wrong Core instance URI")
	}
}

func TestMTLSHandshakeRejectsDurablyRevokedPeer(t *testing.T) {
	ca, caKey, _ := testMTLSAuthority(t)
	trust, err := newIssuerTrustSet("yvsou.test", ca, caKey)
	if err != nil {
		t.Fatal(err)
	}
	now := time.Now().UTC()
	trust.now = func() time.Time { return now }

	const clientURI = "spiffe://yvsou.test/prod/core/core-prod-01"
	const serverURI = "spiffe://yvsou.test/prod/plugins/eduplugin/instances/instance-1"
	clientIdentity := testMTLSLeaf(t, ca, caKey.(*ecdsa.PrivateKey), clientURI, x509.ExtKeyUsageClientAuth, false)
	serverIdentity := testMTLSLeaf(t, ca, caKey.(*ecdsa.PrivateKey), serverURI, x509.ExtKeyUsageServerAuth, false)
	clientCert, err := x509.ParseCertificate(clientIdentity.Certificate[0])
	if err != nil {
		t.Fatal(err)
	}
	revocations, err := loadDurableRevocationStore(filepath.Join(t.TempDir(), "pki"), uint32(testEffectiveUID()), now)
	if err != nil {
		t.Fatal(err)
	}
	clientConfig, err := newMTLSClientConfigWithIssuerTrustAndDurableRevocations(clientIdentity, trust, serverURI, revocations)
	if err != nil {
		t.Fatal(err)
	}
	serverConfig, err := newMTLSServerConfigWithIssuerTrustAndDurableRevocations(serverIdentity, trust, clientURI, revocations)
	if err != nil {
		t.Fatal(err)
	}
	if err := revocations.revoke(clientCert.SerialNumber.Text(16), now); err != nil {
		t.Fatal(err)
	}
	_, serverErr := runMTLSHandshake(clientConfig, serverConfig)
	if serverErr == nil {
		t.Fatal("server completed mTLS with a durably revoked Core certificate")
	}
}

func testEffectiveUID() uint32 {
	return uint32(os.Geteuid())
}
