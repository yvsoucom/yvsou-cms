// SPDX-FileCopyrightText: 2024-2026 Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

//go:build linux

package main

import (
	"crypto/tls"
	"crypto/x509"
	"math/big"
	"testing"
	"time"
)

func TestCertificateLifecycleIssuesDistinctPerInstanceIdentities(t *testing.T) {
	ca, caKey, _ := testMTLSAuthority(t)
	lifecycle, err := newCertificateLifecycle("yvsou.test", ca, caKey, defaultPluginCertificateValidity)
	if err != nil {
		t.Fatal(err)
	}
	first, err := lifecycle.issue("instance-1", "eduplugin")
	if err != nil {
		t.Fatal(err)
	}
	second, err := lifecycle.issue("instance-2", "eduplugin")
	if err != nil {
		t.Fatal(err)
	}
	if first.URI == second.URI || first.Serial == second.Serial {
		t.Fatal("different plugin instances received a shared identity")
	}
	parsed, err := x509.ParseCertificate(first.CertChain[0])
	if err != nil {
		t.Fatal(err)
	}
	if len(parsed.URIs) != 1 || parsed.URIs[0].String() != first.URI {
		t.Fatal("issued certificate does not contain its exact SPIFFE URI")
	}
	if !containsExtKeyUsage(parsed.ExtKeyUsage, x509.ExtKeyUsageServerAuth) ||
		!containsExtKeyUsage(parsed.ExtKeyUsage, x509.ExtKeyUsageClientAuth) {
		t.Fatal("plugin identity must support both sides of bidirectional mTLS")
	}
	if lifecycle.isRevoked(parsed.SerialNumber) {
		t.Fatal("newly issued identity is unexpectedly revoked")
	}
}

func TestCertificateLifecycleRenewalRevokesPreviousSerial(t *testing.T) {
	ca, caKey, _ := testMTLSAuthority(t)
	lifecycle, err := newCertificateLifecycle("yvsou.test", ca, caKey, defaultPluginCertificateValidity)
	if err != nil {
		t.Fatal(err)
	}
	oldIdentity, err := lifecycle.issue("instance-1", "eduplugin")
	if err != nil {
		t.Fatal(err)
	}
	oldCert, err := x509.ParseCertificate(oldIdentity.CertChain[0])
	if err != nil {
		t.Fatal(err)
	}
	newIdentity, err := lifecycle.renew("instance-1", "eduplugin")
	if err != nil {
		t.Fatal(err)
	}
	newCert, err := x509.ParseCertificate(newIdentity.CertChain[0])
	if err != nil {
		t.Fatal(err)
	}
	if oldIdentity.Serial == newIdentity.Serial || oldIdentity.URI != newIdentity.URI {
		t.Fatal("renewal must preserve instance identity and replace the certificate serial")
	}
	if !lifecycle.isRevoked(oldCert.SerialNumber) {
		t.Fatal("renewal did not revoke the previous certificate")
	}
	if lifecycle.isRevoked(newCert.SerialNumber) {
		t.Fatal("renewal revoked the replacement certificate")
	}
	if _, ok := lifecycle.identity("instance-1"); !ok {
		t.Fatal("renewal removed the active identity")
	}
}

func TestCertificateLifecycleRevocationRemovesActiveIdentity(t *testing.T) {
	ca, caKey, _ := testMTLSAuthority(t)
	lifecycle, err := newCertificateLifecycle("yvsou.test", ca, caKey, defaultPluginCertificateValidity)
	if err != nil {
		t.Fatal(err)
	}
	identity, err := lifecycle.issue("instance-1", "eduplugin")
	if err != nil {
		t.Fatal(err)
	}
	cert, err := x509.ParseCertificate(identity.CertChain[0])
	if err != nil {
		t.Fatal(err)
	}
	if err := lifecycle.revoke("instance-1"); err != nil {
		t.Fatal(err)
	}
	if !lifecycle.isRevoked(cert.SerialNumber) {
		t.Fatal("revoked certificate serial is not rejected")
	}
	if _, ok := lifecycle.identity("instance-1"); ok {
		t.Fatal("revoked identity remains active")
	}
	if err := lifecycle.revoke("instance-1"); err == nil {
		t.Fatal("unknown identity revocation unexpectedly succeeded")
	}
}

func TestCertificateLifecycleRejectsInvalidIssuerAndIdentity(t *testing.T) {
	ca, caKey, _ := testMTLSAuthority(t)
	for _, domain := range []string{"", "https://example.test", "user@example.test", "example.test/path"} {
		if _, err := newCertificateLifecycle(domain, ca, caKey, defaultPluginCertificateValidity); err == nil {
			t.Errorf("accepted invalid trust domain %q", domain)
		}
	}
	if _, err := newCertificateLifecycle("yvsou.test", ca, caKey, 0); err == nil {
		t.Fatal("accepted zero certificate validity")
	}
	lifecycle, err := newCertificateLifecycle("yvsou.test", ca, caKey, defaultPluginCertificateValidity)
	if err != nil {
		t.Fatal(err)
	}
	for _, item := range []struct{ id, plugin string }{
		{"../escape", "eduplugin"},
		{"instance-1", "InvalidPlugin"},
	} {
		if _, err := lifecycle.issue(item.id, item.plugin); err == nil {
			t.Errorf("accepted invalid instance identity: %+v", item)
		}
	}
	if _, err := lifecycle.renew("missing", "eduplugin"); err == nil {
		t.Fatal("renewal unexpectedly created a missing identity")
	}
}

func TestCertificateLifecycleDoesNotAcceptMismatchedIssuerKey(t *testing.T) {
	ca, _, _ := testMTLSAuthority(t)
	_, otherKey, _ := testMTLSAuthority(t)
	if _, err := newCertificateLifecycle("yvsou.test", ca, otherKey, defaultPluginCertificateValidity); err == nil {
		t.Fatal("accepted a signing key that does not match the issuer certificate")
	}
}

func containsExtKeyUsage(usages []x509.ExtKeyUsage, expected x509.ExtKeyUsage) bool {
	for _, usage := range usages {
		if usage == expected {
			return true
		}
	}
	return false
}

func TestCertificateLifecycleSerialRevocationUsesCanonicalHex(t *testing.T) {
	ca, caKey, _ := testMTLSAuthority(t)
	lifecycle, err := newCertificateLifecycle("yvsou.test", ca, caKey, defaultPluginCertificateValidity)
	if err != nil {
		t.Fatal(err)
	}
	lifecycle.revoked["ab"] = struct{}{}
	if !lifecycle.isRevoked(big.NewInt(171)) {
		t.Fatal("serial revocation lookup did not use canonical hexadecimal encoding")
	}
	if !lifecycle.isRevoked(nil) {
		t.Fatal("missing serial must fail closed")
	}
}

func TestCertificateLifecycleIssuedCertificateHasBoundedValidity(t *testing.T) {
	ca, caKey, _ := testMTLSAuthority(t)
	lifecycle, err := newCertificateLifecycle("yvsou.test", ca, caKey, time.Hour)
	if err != nil {
		t.Fatal(err)
	}
	identity, err := lifecycle.issue("instance-1", "eduplugin")
	if err != nil {
		t.Fatal(err)
	}
	cert, err := x509.ParseCertificate(identity.CertChain[0])
	if err != nil {
		t.Fatal(err)
	}
	if cert.NotAfter.Sub(cert.NotBefore) > time.Hour+time.Minute {
		t.Fatal("issued certificate exceeds configured validity")
	}
}

func TestVerifiedMTLSPeerRejectsRevokedCertificate(t *testing.T) {
	ca, caKey, roots := testMTLSAuthority(t)
	lifecycle, err := newCertificateLifecycle("yvsou.test", ca, caKey, defaultPluginCertificateValidity)
	if err != nil {
		t.Fatal(err)
	}
	identity, err := lifecycle.issue("instance-1", "eduplugin")
	if err != nil {
		t.Fatal(err)
	}
	cert, err := x509.ParseCertificate(identity.CertChain[0])
	if err != nil {
		t.Fatal(err)
	}
	verify, err := verifiedMTLSPeerConfigWithRevocation(roots, identity.URI, x509.ExtKeyUsageServerAuth, lifecycle.isRevoked)
	if err != nil {
		t.Fatal(err)
	}
	state := tls.ConnectionState{HandshakeComplete: true, PeerCertificates: []*x509.Certificate{cert}}
	if err := verify(state); err != nil {
		t.Fatalf("valid non-revoked peer rejected: %v", err)
	}
	if err := lifecycle.revoke("instance-1"); err != nil {
		t.Fatal(err)
	}
	if err := verify(state); err == nil {
		t.Fatal("revoked certificate was accepted by the peer verifier")
	}
}
