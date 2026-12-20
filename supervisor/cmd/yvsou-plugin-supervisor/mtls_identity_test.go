// SPDX-FileCopyrightText: 2024-2026 Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

//go:build linux

package main

import (
	"crypto/ecdsa"
	"crypto/elliptic"
	"crypto/rand"
	"crypto/tls"
	"crypto/x509"
	"crypto/x509/pkix"
	"fmt"
	"math/big"
	"net/http"
	"net/http/httptest"
	"net/url"
	"testing"
	"time"
)

func testMTLSAuthority(t *testing.T) (*x509.Certificate, *ecdsa.PrivateKey, *x509.CertPool) {
	t.Helper()
	key, err := ecdsa.GenerateKey(elliptic.P256(), rand.Reader)
	if err != nil {
		t.Fatal(err)
	}
	now := time.Now()
	template := &x509.Certificate{
		SerialNumber: big.NewInt(1),
		Subject:      pkix.Name{CommonName: "test root"},
		NotBefore:    now.Add(-time.Minute), NotAfter: now.Add(time.Hour),
		IsCA: true, BasicConstraintsValid: true,
		KeyUsage: x509.KeyUsageCertSign | x509.KeyUsageCRLSign,
	}
	der, err := x509.CreateCertificate(rand.Reader, template, template, &key.PublicKey, key)
	if err != nil {
		t.Fatal(err)
	}
	cert, err := x509.ParseCertificate(der)
	if err != nil {
		t.Fatal(err)
	}
	roots := x509.NewCertPool()
	roots.AddCert(cert)
	return cert, key, roots
}

func testMTLSLeaf(t *testing.T, ca *x509.Certificate, caKey *ecdsa.PrivateKey, uri string, usage x509.ExtKeyUsage, expired bool) tls.Certificate {
	t.Helper()
	key, err := ecdsa.GenerateKey(elliptic.P256(), rand.Reader)
	if err != nil {
		t.Fatal(err)
	}
	parsedURI, err := url.Parse(uri)
	if err != nil {
		t.Fatal(err)
	}
	now := time.Now()
	notBefore, notAfter := now.Add(-time.Minute), now.Add(time.Hour)
	if expired {
		notBefore, notAfter = now.Add(-2*time.Hour), now.Add(-time.Hour)
	}
	template := &x509.Certificate{
		SerialNumber: big.NewInt(now.UnixNano()),
		Subject:      pkix.Name{CommonName: "test leaf"},
		NotBefore:    notBefore, NotAfter: notAfter,
		KeyUsage:    x509.KeyUsageDigitalSignature,
		ExtKeyUsage: []x509.ExtKeyUsage{usage},
		URIs:        []*url.URL{parsedURI},
	}
	der, err := x509.CreateCertificate(rand.Reader, template, ca, &key.PublicKey, caKey)
	if err != nil {
		t.Fatal(err)
	}
	return tls.Certificate{Certificate: [][]byte{der}, PrivateKey: key}
}

func TestVerifiedMTLSPeerRequiresTrustedExactURIAndUsage(t *testing.T) {
	ca, caKey, roots := testMTLSAuthority(t)
	const expected = "spiffe://yvsou/prod/plugins/eduplugin/instances/instance-1"
	leaf := testMTLSLeaf(t, ca, caKey, expected, x509.ExtKeyUsageServerAuth, false)
	parsed, err := x509.ParseCertificate(leaf.Certificate[0])
	if err != nil {
		t.Fatal(err)
	}
	verify, err := verifiedMTLSPeerConfig(roots, expected, x509.ExtKeyUsageServerAuth)
	if err != nil {
		t.Fatal(err)
	}
	state := tls.ConnectionState{HandshakeComplete: true, PeerCertificates: []*x509.Certificate{parsed}}
	if err := verify(state); err != nil {
		t.Fatalf("valid peer rejected: %v", err)
	}

	wrongURI, err := verifiedMTLSPeerConfig(roots, "spiffe://yvsou/prod/plugins/eduplugin/instances/other", x509.ExtKeyUsageServerAuth)
	if err != nil {
		t.Fatal(err)
	}
	if err := wrongURI(state); err == nil {
		t.Fatal("peer with wrong instance identity was accepted")
	}
	wrongUsage, err := verifiedMTLSPeerConfig(roots, expected, x509.ExtKeyUsageClientAuth)
	if err != nil {
		t.Fatal(err)
	}
	if err := wrongUsage(state); err == nil {
		t.Fatal("server certificate without client-auth EKU was accepted")
	}
}

func TestVerifiedMTLSPeerRequiresSPIFFEURI(t *testing.T) {
	roots := x509.NewCertPool()
	invalid := []string{
		"https://yvsou/prod/plugins/eduplugin/instances/instance-1",
		"spiffe://yvsou",
		"spiffe://yvsou/",
		"spiffe://user@yvsou/prod/plugins/eduplugin/instances/instance-1",
		"spiffe://yvsou:8443/prod/plugins/eduplugin/instances/instance-1",
		"spiffe://yvsou/prod/plugins/eduplugin/instances/instance-1?debug=1",
		"spiffe://yvsou/prod/plugins/eduplugin/instances/instance-1#fragment",
	}
	for _, uri := range invalid {
		if _, err := verifiedMTLSPeerConfig(roots, uri, x509.ExtKeyUsageServerAuth); err == nil {
			t.Errorf("accepted invalid peer identity URI %q", uri)
		}
	}
}

func TestVerifiedMTLSPeerRejectsMissingExpiredAndUntrustedCertificates(t *testing.T) {
	ca, caKey, roots := testMTLSAuthority(t)
	const expected = "spiffe://yvsou/prod/plugins/eduplugin/instances/instance-1"
	verify, err := verifiedMTLSPeerConfig(roots, expected, x509.ExtKeyUsageServerAuth)
	if err != nil {
		t.Fatal(err)
	}
	if err := verify(tls.ConnectionState{HandshakeComplete: true}); err == nil {
		t.Fatal("missing peer certificate was accepted")
	}

	expired := testMTLSLeaf(t, ca, caKey, expected, x509.ExtKeyUsageServerAuth, true)
	expiredCert, err := x509.ParseCertificate(expired.Certificate[0])
	if err != nil {
		t.Fatal(err)
	}
	if err := verify(tls.ConnectionState{HandshakeComplete: true, PeerCertificates: []*x509.Certificate{expiredCert}}); err == nil {
		t.Fatal("expired peer certificate was accepted")
	}

	otherCA, otherKey, _ := testMTLSAuthority(t)
	untrusted := testMTLSLeaf(t, otherCA, otherKey, expected, x509.ExtKeyUsageServerAuth, false)
	untrustedCert, err := x509.ParseCertificate(untrusted.Certificate[0])
	if err != nil {
		t.Fatal(err)
	}
	if err := verify(tls.ConnectionState{HandshakeComplete: true, PeerCertificates: []*x509.Certificate{untrustedCert}}); err == nil {
		t.Fatal("untrusted peer certificate was accepted")
	}
}

func TestMTLSConfigBuildersRequireLocalIdentityAndTLS13(t *testing.T) {
	ca, caKey, roots := testMTLSAuthority(t)
	serverID := testMTLSLeaf(t, ca, caKey, "spiffe://yvsou/prod/plugins/eduplugin/instances/instance-1", x509.ExtKeyUsageServerAuth, false)
	clientID := testMTLSLeaf(t, ca, caKey, "spiffe://yvsou/prod/core/core-prod-01", x509.ExtKeyUsageClientAuth, false)

	client, err := newMTLSClientConfig(clientID, roots, "spiffe://yvsou/prod/plugins/eduplugin/instances/instance-1")
	if err != nil {
		t.Fatal(err)
	}
	if client.MinVersion != tls.VersionTLS13 || client.VerifyConnection == nil || !client.InsecureSkipVerify {
		t.Fatal("client config does not enforce the custom TLS 1.3 verifier")
	}
	server, err := newMTLSServerConfig(serverID, roots, "spiffe://yvsou/prod/core/core-prod-01")
	if err != nil {
		t.Fatal(err)
	}
	if server.MinVersion != tls.VersionTLS13 || server.ClientAuth != tls.RequireAnyClientCert || server.VerifyConnection == nil {
		t.Fatal("server config does not require verified mutual TLS")
	}
	if _, err := newMTLSClientConfig(tls.Certificate{}, roots, "spiffe://yvsou/prod/plugins/eduplugin/instances/instance-1"); err == nil {
		t.Fatal("client config accepted a missing local identity")
	}
}

func runMTLSHandshake(t *testing.T, clientIdentity, serverIdentity tls.Certificate, roots *x509.CertPool, expectedServerURI, expectedClientURI string) error {
	t.Helper()
	clientConfig, err := newMTLSClientConfig(clientIdentity, roots, expectedServerURI)
	if err != nil {
		t.Fatal(err)
	}
	serverConfig, err := newMTLSServerConfig(serverIdentity, roots, expectedClientURI)
	if err != nil {
		t.Fatal(err)
	}
	serverConfig.ClientCAs = roots

	server := httptest.NewUnstartedServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		w.WriteHeader(http.StatusNoContent)
	}))
	server.TLS = serverConfig
	server.StartTLS()
	defer server.Close()

	transport := &http.Transport{TLSClientConfig: clientConfig}
	defer transport.CloseIdleConnections()
	client := &http.Client{Transport: transport, Timeout: 3 * time.Second}
	response, err := client.Get(server.URL)
	if err != nil {
		return err
	}
	defer response.Body.Close()
	if response.StatusCode != http.StatusNoContent {
		return fmt.Errorf("unexpected health response status: %d", response.StatusCode)
	}
	return nil
}

func TestMTLSConfigBuildersCompleteBidirectionalHandshake(t *testing.T) {
	ca, caKey, roots := testMTLSAuthority(t)
	const (
		pluginURI = "spiffe://yvsou/prod/plugins/eduplugin/instances/instance-1"
		coreURI   = "spiffe://yvsou/prod/core/core-prod-01"
	)
	pluginIdentity := testMTLSLeaf(t, ca, caKey, pluginURI, x509.ExtKeyUsageServerAuth, false)
	coreIdentity := testMTLSLeaf(t, ca, caKey, coreURI, x509.ExtKeyUsageClientAuth, false)

	if err := runMTLSHandshake(t, coreIdentity, pluginIdentity, roots, pluginURI, coreURI); err != nil {
		t.Fatalf("valid bidirectional mTLS handshake failed: %v", err)
	}
}

func TestMTLSConfigBuildersRejectWrongInstanceOnEitherSide(t *testing.T) {
	ca, caKey, roots := testMTLSAuthority(t)
	const (
		pluginURI      = "spiffe://yvsou/prod/plugins/eduplugin/instances/instance-1"
		otherPluginURI = "spiffe://yvsou/prod/plugins/eduplugin/instances/instance-2"
		coreURI        = "spiffe://yvsou/prod/core/core-prod-01"
		otherCoreURI   = "spiffe://yvsou/prod/core/core-prod-02"
	)
	pluginIdentity := testMTLSLeaf(t, ca, caKey, pluginURI, x509.ExtKeyUsageServerAuth, false)
	coreIdentity := testMTLSLeaf(t, ca, caKey, coreURI, x509.ExtKeyUsageClientAuth, false)

	if err := runMTLSHandshake(t, coreIdentity, pluginIdentity, roots, pluginURI, otherCoreURI); err == nil {
		t.Fatal("server accepted a client certificate for another Core identity")
	}
	if err := runMTLSHandshake(t, coreIdentity, pluginIdentity, roots, otherPluginURI, coreURI); err == nil {
		t.Fatal("client accepted a server certificate for another plugin instance")
	}
}
