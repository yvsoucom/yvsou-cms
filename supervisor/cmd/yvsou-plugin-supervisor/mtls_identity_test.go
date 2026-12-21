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
	"math/big"
	"net/url"
	"os"
	"path/filepath"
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
		URIs:     []*url.URL{{Scheme: "spiffe", Host: "yvsou.test"}},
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
	if server.MinVersion != tls.VersionTLS13 || server.ClientAuth != tls.RequireAndVerifyClientCert || server.VerifyConnection == nil {
		t.Fatal("server config does not require verified mutual TLS")
	}
	if _, err := newMTLSClientConfig(tls.Certificate{}, roots, "spiffe://yvsou/prod/plugins/eduplugin/instances/instance-1"); err == nil {
		t.Fatal("client config accepted a missing local identity")
	}
}

func TestMTLSConfigBuildersTrackIssuerRotation(t *testing.T) {
	now := time.Now().UTC().Truncate(time.Second)
	uid := uint32(os.Geteuid())
	oldCA, oldKey, err := loadOrCreateTrustedIssuer(filepath.Join(t.TempDir(), "old"), "yvsou.test", uid, now)
	if err != nil {
		t.Fatal(err)
	}
	newCA, newKey, err := loadOrCreateTrustedIssuer(filepath.Join(t.TempDir(), "new"), "yvsou.test", uid, now)
	if err != nil {
		t.Fatal(err)
	}
	trust, err := newIssuerTrustSet("yvsou.test", oldCA, oldKey)
	if err != nil {
		t.Fatal(err)
	}
	trust.now = func() time.Time { return now }

	const serverURI = "spiffe://yvsou.test/prod/plugins/eduplugin/instances/instance-1"
	const clientURI = "spiffe://yvsou.test/prod/core/core-prod-01"
	localClient := testMTLSLeaf(t, oldCA, oldKey.(*ecdsa.PrivateKey), clientURI, x509.ExtKeyUsageClientAuth, false)
	localServer := testMTLSLeaf(t, oldCA, oldKey.(*ecdsa.PrivateKey), serverURI, x509.ExtKeyUsageServerAuth, false)
	clientConfig, err := newMTLSClientConfigWithIssuerTrust(localClient, trust, serverURI)
	if err != nil {
		t.Fatal(err)
	}
	serverConfig, err := newMTLSServerConfigWithIssuerTrust(localServer, trust, clientURI)
	if err != nil {
		t.Fatal(err)
	}
	if clientConfig.MinVersion != tls.VersionTLS13 || clientConfig.VerifyConnection == nil ||
		serverConfig.MinVersion != tls.VersionTLS13 || serverConfig.ClientAuth != tls.RequireAndVerifyClientCert ||
		serverConfig.VerifyConnection == nil {
		t.Fatal("issuer-trust TLS builders did not preserve mutual TLS requirements")
	}
	if _, err := newMTLSClientConfigWithIssuerTrust(localClient, nil, serverURI); err == nil {
		t.Fatal("client config accepted nil issuer trust")
	}
	if _, err := newMTLSServerConfigWithIssuerTrust(localServer, nil, clientURI); err == nil {
		t.Fatal("server config accepted nil issuer trust")
	}

	oldServer := testMTLSLeaf(t, oldCA, oldKey.(*ecdsa.PrivateKey), serverURI, x509.ExtKeyUsageServerAuth, false)
	oldClient := testMTLSLeaf(t, oldCA, oldKey.(*ecdsa.PrivateKey), clientURI, x509.ExtKeyUsageClientAuth, false)
	parse := func(cert tls.Certificate) *x509.Certificate {
		t.Helper()
		parsed, parseErr := x509.ParseCertificate(cert.Certificate[0])
		if parseErr != nil {
			t.Fatal(parseErr)
		}
		return parsed
	}
	oldServerState := tls.ConnectionState{HandshakeComplete: true, PeerCertificates: []*x509.Certificate{parse(oldServer)}}
	oldClientState := tls.ConnectionState{HandshakeComplete: true, PeerCertificates: []*x509.Certificate{parse(oldClient)}}
	if err := clientConfig.VerifyConnection(oldServerState); err != nil {
		t.Fatalf("client rejected old issuer before rotation: %v", err)
	}
	if err := serverConfig.VerifyConnection(oldClientState); err != nil {
		t.Fatalf("server rejected old issuer before rotation: %v", err)
	}

	const overlap = 10 * time.Minute
	if err := trust.rotate(newCA, newKey, overlap); err != nil {
		t.Fatal(err)
	}
	newServer := testMTLSLeaf(t, newCA, newKey.(*ecdsa.PrivateKey), serverURI, x509.ExtKeyUsageServerAuth, false)
	newClient := testMTLSLeaf(t, newCA, newKey.(*ecdsa.PrivateKey), clientURI, x509.ExtKeyUsageClientAuth, false)
	newServerState := tls.ConnectionState{HandshakeComplete: true, PeerCertificates: []*x509.Certificate{parse(newServer)}}
	newClientState := tls.ConnectionState{HandshakeComplete: true, PeerCertificates: []*x509.Certificate{parse(newClient)}}

	overlapChecks := []struct {
		name  string
		check func(tls.ConnectionState) error
		state tls.ConnectionState
	}{
		{"client old issuer", clientConfig.VerifyConnection, oldServerState},
		{"client new issuer", clientConfig.VerifyConnection, newServerState},
		{"server old issuer", serverConfig.VerifyConnection, oldClientState},
		{"server new issuer", serverConfig.VerifyConnection, newClientState},
	}
	for _, check := range overlapChecks {
		if err := check.check(check.state); err != nil {
			t.Errorf("%s rejected during overlap: %v", check.name, err)
		}
	}

	now = now.Add(overlap + time.Second)
	if err := clientConfig.VerifyConnection(oldServerState); err == nil {
		t.Fatal("client continued trusting retired issuer")
	}
	if err := serverConfig.VerifyConnection(oldClientState); err == nil {
		t.Fatal("server continued trusting retired issuer")
	}
	if err := clientConfig.VerifyConnection(newServerState); err != nil {
		t.Fatalf("client rejected new issuer after overlap: %v", err)
	}
	if err := serverConfig.VerifyConnection(newClientState); err != nil {
		t.Fatalf("server rejected new issuer after overlap: %v", err)
	}
}

func TestMTLSPeerVerifierTracksIssuerRotationWithoutRebuild(t *testing.T) {
	now := time.Now().UTC().Truncate(time.Second)
	uid := uint32(os.Geteuid())
	oldCA, oldKey, err := loadOrCreateTrustedIssuer(filepath.Join(t.TempDir(), "old"), "yvsou.test", uid, now)
	if err != nil {
		t.Fatal(err)
	}
	newCA, newKey, err := loadOrCreateTrustedIssuer(filepath.Join(t.TempDir(), "new"), "yvsou.test", uid, now)
	if err != nil {
		t.Fatal(err)
	}
	trust, err := newIssuerTrustSet("yvsou.test", oldCA, oldKey)
	if err != nil {
		t.Fatal(err)
	}
	trust.now = func() time.Time { return now }

	const peerURI = "spiffe://yvsou.test/prod/plugins/eduplugin/instances/instance-1"
	oldIdentity := testMTLSLeaf(t, oldCA, oldKey.(*ecdsa.PrivateKey), peerURI, x509.ExtKeyUsageServerAuth, false)
	oldPeer, err := x509.ParseCertificate(oldIdentity.Certificate[0])
	if err != nil {
		t.Fatal(err)
	}
	verify, err := verifiedMTLSPeerConfigWithIssuerTrust(trust, peerURI, x509.ExtKeyUsageServerAuth, nil)
	if err != nil {
		t.Fatal(err)
	}
	state := tls.ConnectionState{HandshakeComplete: true, PeerCertificates: []*x509.Certificate{oldPeer}}
	if err := verify(state); err != nil {
		t.Fatalf("old issuer was rejected before rotation: %v", err)
	}

	const overlap = 10 * time.Minute
	if err := trust.rotate(newCA, newKey, overlap); err != nil {
		t.Fatal(err)
	}
	if err := verify(state); err != nil {
		t.Fatalf("old issuer was rejected during overlap: %v", err)
	}
	newIdentity := testMTLSLeaf(t, newCA, newKey.(*ecdsa.PrivateKey), peerURI, x509.ExtKeyUsageServerAuth, false)
	newPeer, err := x509.ParseCertificate(newIdentity.Certificate[0])
	if err != nil {
		t.Fatal(err)
	}
	newState := tls.ConnectionState{HandshakeComplete: true, PeerCertificates: []*x509.Certificate{newPeer}}
	if err := verify(newState); err != nil {
		t.Fatalf("new issuer was rejected during overlap: %v", err)
	}

	now = now.Add(overlap + time.Second)
	if err := verify(state); err == nil {
		t.Fatal("old issuer remained trusted after overlap expiry")
	}
	if err := verify(newState); err != nil {
		t.Fatalf("new issuer was rejected after overlap expiry: %v", err)
	}
}

func TestMTLSServerConfigUsesDurableRevocationStore(t *testing.T) {
	ca, caKey, roots := testMTLSAuthority(t)
	const clientURI = "spiffe://yvsou/prod/core/core-prod-01"
	const serverURI = "spiffe://yvsou/prod/plugins/eduplugin/instances/instance-1"
	clientIdentity := testMTLSLeaf(t, ca, caKey, clientURI, x509.ExtKeyUsageClientAuth, false)
	serverIdentity := testMTLSLeaf(t, ca, caKey, serverURI, x509.ExtKeyUsageServerAuth, false)
	clientCert, err := x509.ParseCertificate(clientIdentity.Certificate[0])
	if err != nil {
		t.Fatal(err)
	}
	store, err := loadDurableRevocationStore(filepath.Join(t.TempDir(), "pki"), uint32(os.Geteuid()), time.Now())
	if err != nil {
		t.Fatal(err)
	}
	serverConfig, err := newMTLSServerConfigWithDurableRevocations(serverIdentity, roots, clientURI, store)
	if err != nil {
		t.Fatal(err)
	}
	state := tls.ConnectionState{HandshakeComplete: true, PeerCertificates: []*x509.Certificate{clientCert}}
	if err := serverConfig.VerifyConnection(state); err != nil {
		t.Fatalf("valid client certificate was rejected: %v", err)
	}
	if err := store.revoke(clientCert.SerialNumber.Text(16), time.Now()); err != nil {
		t.Fatal(err)
	}
	if err := serverConfig.VerifyConnection(state); err == nil {
		t.Fatal("mTLS verifier accepted a certificate revoked in the durable store")
	}
}

func TestMTLSIssuerTrustConfigsEnforceDurableRevocationsInBothDirections(t *testing.T) {
	now := time.Now().UTC().Truncate(time.Second)
	ca, caKey, err := loadOrCreateTrustedIssuer(filepath.Join(t.TempDir(), "issuer"), "yvsou.test", uint32(os.Geteuid()), now)
	if err != nil {
		t.Fatal(err)
	}
	trust, err := newIssuerTrustSet("yvsou.test", ca, caKey)
	if err != nil {
		t.Fatal(err)
	}
	trust.now = func() time.Time { return now }

	const clientURI = "spiffe://yvsou.test/prod/core/core-prod-01"
	const serverURI = "spiffe://yvsou.test/prod/plugins/eduplugin/instances/instance-1"
	clientIdentity := testMTLSLeaf(t, ca, caKey.(*ecdsa.PrivateKey), clientURI, x509.ExtKeyUsageClientAuth, false)
	serverIdentity := testMTLSLeaf(t, ca, caKey.(*ecdsa.PrivateKey), serverURI, x509.ExtKeyUsageServerAuth, false)
	clientPeer, err := x509.ParseCertificate(clientIdentity.Certificate[0])
	if err != nil {
		t.Fatal(err)
	}
	serverPeer, err := x509.ParseCertificate(serverIdentity.Certificate[0])
	if err != nil {
		t.Fatal(err)
	}

	store, err := loadDurableRevocationStore(filepath.Join(t.TempDir(), "pki"), uint32(os.Geteuid()), now)
	if err != nil {
		t.Fatal(err)
	}
	clientConfig, err := newMTLSClientConfigWithIssuerTrustAndDurableRevocations(clientIdentity, trust, serverURI, store)
	if err != nil {
		t.Fatal(err)
	}
	serverConfig, err := newMTLSServerConfigWithIssuerTrustAndDurableRevocations(serverIdentity, trust, clientURI, store)
	if err != nil {
		t.Fatal(err)
	}

	clientState := tls.ConnectionState{HandshakeComplete: true, PeerCertificates: []*x509.Certificate{serverPeer}}
	serverState := tls.ConnectionState{HandshakeComplete: true, PeerCertificates: []*x509.Certificate{clientPeer}}
	if err := clientConfig.VerifyConnection(clientState); err != nil {
		t.Fatalf("client rejected valid server before revocation: %v", err)
	}
	if err := serverConfig.VerifyConnection(serverState); err != nil {
		t.Fatalf("server rejected valid client before revocation: %v", err)
	}

	if err := store.revoke(clientPeer.SerialNumber.Text(16), now); err != nil {
		t.Fatal(err)
	}
	if err := serverConfig.VerifyConnection(serverState); err == nil {
		t.Fatal("server accepted a client certificate revoked after TLS config creation")
	}
	if err := clientConfig.VerifyConnection(clientState); err != nil {
		t.Fatalf("client unexpectedly rejected the still-valid server: %v", err)
	}

	if err := store.revoke(serverPeer.SerialNumber.Text(16), now); err != nil {
		t.Fatal(err)
	}
	if err := clientConfig.VerifyConnection(clientState); err == nil {
		t.Fatal("client accepted a server certificate revoked after TLS config creation")
	}
}
