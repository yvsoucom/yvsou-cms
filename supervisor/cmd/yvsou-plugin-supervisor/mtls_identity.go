// SPDX-FileCopyrightText: 2024-2026 Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

//go:build linux

package main

import (
	"crypto/tls"
	"crypto/x509"
	"errors"
	"fmt"
	"net/url"
	"time"
)

const minimumMTLSVersion = tls.VersionTLS13

// verifiedMTLSPeerConfig builds a TLS configuration whose peer is accepted
// only when its chain validates against roots and its sole URI SAN matches
// the Supervisor-selected identity. The caller must provide the expected
// identity from trusted instance state, never from the connecting peer.
func verifiedMTLSPeerConfig(roots *x509.CertPool, expectedURI string, usage x509.ExtKeyUsage) (func(tls.ConnectionState) error, error) {
	return verifiedMTLSPeerConfigWithRevocation(roots, expectedURI, usage, nil)
}

// verifiedMTLSPeerConfigWithRevocation adds a fail-closed serial revocation
// check after normal chain, EKU, and exact URI verification.
func verifiedMTLSPeerConfigWithRevocation(roots *x509.CertPool, expectedURI string, usage x509.ExtKeyUsage, isRevoked func(*x509.Certificate) bool) (func(tls.ConnectionState) error, error) {
	return verifiedMTLSPeerConfigWithRootSource(func() *x509.CertPool { return roots }, expectedURI, usage, isRevoked)
}

// verifiedMTLSPeerConfigWithIssuerTrust reads the active issuer trust set for
// every verification. Rotation overlap and retirement therefore take effect
// on new handshakes without rebuilding long-lived TLS configurations.
func verifiedMTLSPeerConfigWithIssuerTrust(trust *issuerTrustSet, expectedURI string, usage x509.ExtKeyUsage, isRevoked func(*x509.Certificate) bool) (func(tls.ConnectionState) error, error) {
	if trust == nil {
		return nil, errors.New("mTLS issuer trust set is required")
	}
	return verifiedMTLSPeerConfigWithRootSource(trust.roots, expectedURI, usage, isRevoked)
}

func verifiedMTLSPeerConfigWithRootSource(rootSource func() *x509.CertPool, expectedURI string, usage x509.ExtKeyUsage, isRevoked func(*x509.Certificate) bool) (func(tls.ConnectionState) error, error) {
	if rootSource == nil || rootSource() == nil {
		return nil, errors.New("mTLS trust roots are required")
	}
	expected, err := url.Parse(expectedURI)
	if err != nil || expected.Scheme != "spiffe" || expected.Host == "" ||
		expected.User != nil || expected.Port() != "" || expected.Path == "" ||
		expected.Path == "/" || expected.RawQuery != "" || expected.Fragment != "" ||
		expected.Opaque != "" {
		return nil, errors.New("expected peer SPIFFE URI identity is invalid")
	}
	if usage != x509.ExtKeyUsageServerAuth && usage != x509.ExtKeyUsageClientAuth {
		return nil, errors.New("unsupported mTLS peer usage")
	}

	verify := func(state tls.ConnectionState) error {
		roots := rootSource()
		if roots == nil {
			return errors.New("mTLS trust roots are unavailable")
		}
		// VerifyConnection runs during the TLS handshake, before Go marks
		// ConnectionState.HandshakeComplete. The callback itself is the
		// handshake-phase guarantee; requiring that flag here rejects every
		// otherwise-valid peer before authentication can finish.
		if len(state.PeerCertificates) == 0 {
			return errors.New("mTLS peer certificate is missing")
		}
		leaf := state.PeerCertificates[0]
		intermediates := x509.NewCertPool()
		for _, cert := range state.PeerCertificates[1:] {
			intermediates.AddCert(cert)
		}
		_, err := leaf.Verify(x509.VerifyOptions{
			Roots: roots, Intermediates: intermediates,
			KeyUsages:   []x509.ExtKeyUsage{usage},
			CurrentTime: time.Now(),
		})
		if err != nil {
			return fmt.Errorf("mTLS peer certificate chain rejected: %w", err)
		}
		if len(leaf.URIs) != 1 || leaf.URIs[0].String() != expectedURI {
			return errors.New("mTLS peer URI identity mismatch")
		}
		if isRevoked != nil && isRevoked(leaf) {
			return errors.New("mTLS peer certificate is revoked")
		}
		return nil
	}
	return verify, nil
}

// newMTLSClientConfig creates a TLS 1.3 client config. Server certificate
// verification is performed by the explicit chain-and-URI verifier above;
// InsecureSkipVerify disables only Go's default DNS-name check, not trust
// validation. Do not use this without the returned verifier.
func newMTLSClientConfig(identity tls.Certificate, roots *x509.CertPool, expectedServerURI string) (*tls.Config, error) {
	if len(identity.Certificate) == 0 || identity.PrivateKey == nil {
		return nil, errors.New("local mTLS identity certificate and key are required")
	}
	verify, err := verifiedMTLSPeerConfig(roots, expectedServerURI, x509.ExtKeyUsageServerAuth)
	if err != nil {
		return nil, err
	}
	return &tls.Config{
		MinVersion:         minimumMTLSVersion,
		Certificates:       []tls.Certificate{identity},
		InsecureSkipVerify: true, // verified completely by VerifyConnection
		VerifyConnection:   verify,
	}, nil
}

// newMTLSServerConfig requires a client certificate and verifies both its
// issuing chain and its exact URI SAN before the handshake is accepted.
func newMTLSServerConfig(identity tls.Certificate, clientRoots *x509.CertPool, expectedClientURI string) (*tls.Config, error) {
	if len(identity.Certificate) == 0 || identity.PrivateKey == nil {
		return nil, errors.New("local mTLS identity certificate and key are required")
	}
	verify, err := verifiedMTLSPeerConfig(clientRoots, expectedClientURI, x509.ExtKeyUsageClientAuth)
	if err != nil {
		return nil, err
	}
	return &tls.Config{
		MinVersion:       minimumMTLSVersion,
		Certificates:     []tls.Certificate{identity},
		ClientAuth:       tls.RequireAndVerifyClientCert,
		ClientCAs:        clientRoots,
		VerifyConnection: verify,
	}, nil
}

// newMTLSClientConfigWithIssuerTrust binds a long-lived client config to the
// live issuer trust set, so rotation and overlap expiry apply on each handshake.
func newMTLSClientConfigWithIssuerTrust(identity tls.Certificate, trust *issuerTrustSet, expectedServerURI string) (*tls.Config, error) {
	return newMTLSClientConfigWithIssuerTrustAndRevocation(identity, trust, expectedServerURI, nil)
}

// newMTLSServerConfigWithIssuerTrust binds a long-lived server config to the
// live issuer trust set, so client-certificate trust follows issuer rotation.
func newMTLSServerConfigWithIssuerTrust(identity tls.Certificate, trust *issuerTrustSet, expectedClientURI string) (*tls.Config, error) {
	return newMTLSServerConfigWithIssuerTrustAndRevocation(identity, trust, expectedClientURI, nil)
}

// Durable-revocation variants combine live issuer trust with the persisted denylist.
func newMTLSClientConfigWithIssuerTrustAndDurableRevocations(identity tls.Certificate, trust *issuerTrustSet, expectedServerURI string, revocations *durableRevocationStore) (*tls.Config, error) {
	return newMTLSClientConfigWithIssuerTrustAndRevocation(identity, trust, expectedServerURI, durableRevocationChecker(revocations))
}

func newMTLSServerConfigWithIssuerTrustAndDurableRevocations(identity tls.Certificate, trust *issuerTrustSet, expectedClientURI string, revocations *durableRevocationStore) (*tls.Config, error) {
	return newMTLSServerConfigWithIssuerTrustAndRevocation(identity, trust, expectedClientURI, durableRevocationChecker(revocations))
}

func newMTLSClientConfigWithIssuerTrustAndRevocation(identity tls.Certificate, trust *issuerTrustSet, expectedServerURI string, isRevoked func(*x509.Certificate) bool) (*tls.Config, error) {
	if len(identity.Certificate) == 0 || identity.PrivateKey == nil {
		return nil, errors.New("local mTLS identity certificate and key are required")
	}
	verify, err := verifiedMTLSPeerConfigWithIssuerTrust(trust, expectedServerURI, x509.ExtKeyUsageServerAuth, isRevoked)
	if err != nil {
		return nil, err
	}
	return &tls.Config{MinVersion: minimumMTLSVersion, Certificates: []tls.Certificate{identity}, InsecureSkipVerify: true, VerifyConnection: verify}, nil
}

func newMTLSServerConfigWithIssuerTrustAndRevocation(identity tls.Certificate, trust *issuerTrustSet, expectedClientURI string, isRevoked func(*x509.Certificate) bool) (*tls.Config, error) {
	if len(identity.Certificate) == 0 || identity.PrivateKey == nil {
		return nil, errors.New("local mTLS identity certificate and key are required")
	}
	verify, err := verifiedMTLSPeerConfigWithIssuerTrust(trust, expectedClientURI, x509.ExtKeyUsageClientAuth, isRevoked)
	if err != nil {
		return nil, err
	}
	serverConfig := &tls.Config{
		MinVersion: minimumMTLSVersion, Certificates: []tls.Certificate{identity},
		ClientAuth: tls.RequireAndVerifyClientCert, ClientCAs: trust.roots(), VerifyConnection: verify,
	}
	// Advertise the currently trusted issuers in each TLS CertificateRequest.
	// Without ClientCAs, Go falls back to system roots when selecting a client
	// certificate, so valid private-PKI client identities may not be sent.
	serverConfig.GetConfigForClient = func(*tls.ClientHelloInfo) (*tls.Config, error) {
		current := serverConfig.Clone()
		current.GetConfigForClient = nil
		current.ClientCAs = trust.roots()
		return current, nil
	}
	return serverConfig, nil
}

// newMTLSClientConfigWithDurableRevocations binds TLS peer verification to
// the supervisor's persisted revocation denylist. A nil store fails closed.
func newMTLSClientConfigWithDurableRevocations(identity tls.Certificate, roots *x509.CertPool, expectedServerURI string, revocations *durableRevocationStore) (*tls.Config, error) {
	return newMTLSClientConfigWithRevocation(identity, roots, expectedServerURI, durableRevocationChecker(revocations))
}

// newMTLSServerConfigWithDurableRevocations binds client-certificate checks to
// the supervisor's persisted revocation denylist. A nil store fails closed.
func newMTLSServerConfigWithDurableRevocations(identity tls.Certificate, clientRoots *x509.CertPool, expectedClientURI string, revocations *durableRevocationStore) (*tls.Config, error) {
	return newMTLSServerConfigWithRevocation(identity, clientRoots, expectedClientURI, durableRevocationChecker(revocations))
}

func durableRevocationChecker(store *durableRevocationStore) func(*x509.Certificate) bool {
	if store == nil {
		return func(*x509.Certificate) bool { return true }
	}
	return store.isCertificateRevoked
}

// newMTLSClientConfigWithRevocation creates a TLS 1.3 client config that also
// checks the peer certificate against the lifecycle revocation state.
func newMTLSClientConfigWithRevocation(identity tls.Certificate, roots *x509.CertPool, expectedServerURI string, isRevoked func(*x509.Certificate) bool) (*tls.Config, error) {
	if len(identity.Certificate) == 0 || identity.PrivateKey == nil {
		return nil, errors.New("local mTLS identity certificate and key are required")
	}
	verify, err := verifiedMTLSPeerConfigWithRevocation(roots, expectedServerURI, x509.ExtKeyUsageServerAuth, isRevoked)
	if err != nil {
		return nil, err
	}
	return &tls.Config{
		MinVersion: tls.VersionTLS13, Certificates: []tls.Certificate{identity},
		InsecureSkipVerify: true, VerifyConnection: verify,
	}, nil
}

// newMTLSServerConfigWithRevocation requires a client certificate and checks
// its serial against the lifecycle revocation state during the handshake.
func newMTLSServerConfigWithRevocation(identity tls.Certificate, clientRoots *x509.CertPool, expectedClientURI string, isRevoked func(*x509.Certificate) bool) (*tls.Config, error) {
	if len(identity.Certificate) == 0 || identity.PrivateKey == nil {
		return nil, errors.New("local mTLS identity certificate and key are required")
	}
	verify, err := verifiedMTLSPeerConfigWithRevocation(clientRoots, expectedClientURI, x509.ExtKeyUsageClientAuth, isRevoked)
	if err != nil {
		return nil, err
	}
	return &tls.Config{
		MinVersion: tls.VersionTLS13, Certificates: []tls.Certificate{identity},
		ClientAuth: tls.RequireAndVerifyClientCert, ClientCAs: clientRoots, VerifyConnection: verify,
	}, nil
}
