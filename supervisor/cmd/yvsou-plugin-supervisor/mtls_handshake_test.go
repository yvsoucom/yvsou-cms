// SPDX-FileCopyrightText: 2024-2026 Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

//go:build linux

package main

import (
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
func runMTLSHandshake(t *testing.T, clientConfig, serverConfig *tls.Config) (error, error) {
	t.Helper()
	listener, err := net.Listen("tcp", "127.0.0.1:0")
	if err != nil {
		t.Fatal(err)
	}
	defer listener.Close()

	clientConn, err := net.DialTimeout("tcp", listener.Addr().String(), 5*time.Second)
	if err != nil {
		t.Fatal(err)
	}
	defer clientConn.Close()
	serverConn, err := listener.Accept()
	if err != nil {
		t.Fatal(err)
	}
	defer serverConn.Close()

	client := tls.Client(clientConn, clientConfig)
	server := tls.Server(serverConn, serverConfig)
	deadline := time.Now().Add(5 * time.Second)
	_ = clientConn.SetDeadline(deadline)
	_ = serverConn.SetDeadline(deadline)

	clientResult := make(chan error, 1)
	serverResult := make(chan error, 1)
	go func() { clientResult <- client.Handshake() }()
	go func() { serverResult <- server.Handshake() }()

	var clientErr, serverErr error
	first := 0
	select {
	case clientErr = <-clientResult:
		first = 1
	case serverErr = <-serverResult:
		first = 2
	}
	if (first == 1 && clientErr != nil) || (first == 2 && serverErr != nil) {
		// Unblock the opposite handshake when one side rejects its peer.
		_ = clientConn.Close()
		_ = serverConn.Close()
	}
	if first == 1 {
		serverErr = <-serverResult
	} else {
		clientErr = <-clientResult
	}
	return clientErr, serverErr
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
	clientIdentity := testMTLSLeaf(t, ca, caKey, clientURI, x509.ExtKeyUsageClientAuth, false)
	serverIdentity := testMTLSLeaf(t, ca, caKey, serverURI, x509.ExtKeyUsageServerAuth, false)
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
	clientErr, serverErr := runMTLSHandshake(t, clientConfig, serverConfig)
	if clientErr != nil || serverErr != nil {
		t.Fatalf("valid bidirectional mTLS handshake failed: client=%v server=%v", clientErr, serverErr)
	}

	// The same configured transport must reject a peer presenting a different
	// instance identity, even though its certificate chains to the trusted CA.
	wrongServerIdentity := testMTLSLeaf(t, ca, caKey,
		"spiffe://yvsou.test/prod/plugins/eduplugin/instances/other",
		x509.ExtKeyUsageServerAuth, false)
	wrongServerConfig, err := newMTLSServerConfigWithIssuerTrustAndDurableRevocations(wrongServerIdentity, trust, clientURI, revocations)
	if err != nil {
		t.Fatal(err)
	}
	clientErr, _ = runMTLSHandshake(t, clientConfig, wrongServerConfig)
	if clientErr == nil {
		t.Fatal("client accepted a trusted certificate with the wrong server instance URI")
	}

	wrongClientIdentity := testMTLSLeaf(t, ca, caKey,
		"spiffe://yvsou.test/prod/core/another-core",
		x509.ExtKeyUsageClientAuth, false)
	wrongClientConfig, err := newMTLSClientConfigWithIssuerTrustAndDurableRevocations(wrongClientIdentity, trust, serverURI, revocations)
	if err != nil {
		t.Fatal(err)
	}
	_, serverErr = runMTLSHandshake(t, wrongClientConfig, serverConfig)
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
	clientIdentity := testMTLSLeaf(t, ca, caKey, clientURI, x509.ExtKeyUsageClientAuth, false)
	serverIdentity := testMTLSLeaf(t, ca, caKey, serverURI, x509.ExtKeyUsageServerAuth, false)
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
	_, serverErr := runMTLSHandshake(t, clientConfig, serverConfig)
	if serverErr == nil {
		t.Fatal("server completed mTLS with a durably revoked Core certificate")
	}
}

func testEffectiveUID() uint32 {
	return uint32(os.Geteuid())
}
