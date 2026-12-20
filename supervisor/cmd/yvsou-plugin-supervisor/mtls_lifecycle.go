// SPDX-FileCopyrightText: 2024-2026 Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

//go:build linux

package main

import (
	"crypto"
	"crypto/ecdsa"
	"crypto/elliptic"
	"crypto/rand"
	"crypto/x509"
	"errors"
	"fmt"
	"math/big"
	"net/url"
	"strings"
	"sync"
	"time"
)

const (
	defaultPluginCertificateValidity = 24 * time.Hour
	minimumPluginCertificateValidity = time.Minute
	maximumPluginCertificateValidity = 30 * 24 * time.Hour
)

// certificateLifecycle is an in-memory lifecycle primitive, not a production
// CA. Its issuer key, issued identities, and revocation set are intentionally
// not persisted. Do not wire it into runtime activation until a protected,
// durable issuer/key store and revocation distribution are implemented.
type certificateLifecycle struct {
	mu          sync.RWMutex
	trustDomain string
	issuer      *x509.Certificate
	signer      crypto.Signer
	validity    time.Duration
	now         func() time.Time
	identities  map[string]issuedPluginIdentity
	revoked     map[string]struct{}
}

type issuedPluginIdentity struct {
	URI        string
	Serial     string
	NotAfter   time.Time
	CertChain  [][]byte
	PrivateKey crypto.PrivateKey
}

func newCertificateLifecycle(trustDomain string, issuer *x509.Certificate, signer crypto.Signer, validity time.Duration) (*certificateLifecycle, error) {
	if trustDomain == "" || strings.ContainsAny(trustDomain, "/:@?#") {
		return nil, errors.New("SPIFFE trust domain is invalid")
	}
	parsed, err := url.Parse("spiffe://" + trustDomain)
	if err != nil || parsed.Scheme != "spiffe" || parsed.Host != trustDomain || parsed.Path != "" || parsed.User != nil {
		return nil, errors.New("SPIFFE trust domain is invalid")
	}
	if issuer == nil || signer == nil || !issuer.IsCA || !issuer.BasicConstraintsValid ||
		issuer.KeyUsage&x509.KeyUsageCertSign == 0 || issuer.KeyUsage&x509.KeyUsageCRLSign == 0 {
		return nil, errors.New("trusted issuer must be a valid CA with certificate and CRL signing usage")
	}
	if validity < minimumPluginCertificateValidity || validity > maximumPluginCertificateValidity {
		return nil, errors.New("plugin certificate validity is outside the permitted range")
	}
	if !publicKeysEqual(issuer.PublicKey, signer.Public()) {
		return nil, errors.New("issuer signing key does not match its certificate")
	}
	now := time.Now()
	if now.Before(issuer.NotBefore) || !now.Before(issuer.NotAfter) {
		return nil, errors.New("trusted issuer is not currently valid")
	}
	return &certificateLifecycle{
		trustDomain: trustDomain, issuer: issuer, signer: signer, validity: validity,
		now: time.Now, identities: make(map[string]issuedPluginIdentity),
		revoked: make(map[string]struct{}),
	}, nil
}

func publicKeysEqual(a, b crypto.PublicKey) bool {
	derA, errA := x509.MarshalPKIXPublicKey(a)
	derB, errB := x509.MarshalPKIXPublicKey(b)
	return errA == nil && errB == nil && string(derA) == string(derB)
}

func (l *certificateLifecycle) issue(instanceID, plugin string) (issuedPluginIdentity, error) {
	if !idPattern.MatchString(instanceID) || !pluginPattern.MatchString(plugin) {
		return issuedPluginIdentity{}, errors.New("plugin instance identity is invalid")
	}
	l.mu.Lock()
	defer l.mu.Unlock()
	if _, exists := l.identities[instanceID]; exists {
		return issuedPluginIdentity{}, errors.New("plugin instance already has an issued identity")
	}
	return l.issueLocked(instanceID, plugin)
}

// renew issues a new key and certificate before revoking the previous serial.
// The operation is atomic with respect to this process's in-memory state.
func (l *certificateLifecycle) renew(instanceID, plugin string) (issuedPluginIdentity, error) {
	if !idPattern.MatchString(instanceID) || !pluginPattern.MatchString(plugin) {
		return issuedPluginIdentity{}, errors.New("plugin instance identity is invalid")
	}
	l.mu.Lock()
	defer l.mu.Unlock()
	previous, exists := l.identities[instanceID]
	if !exists {
		return issuedPluginIdentity{}, errors.New("plugin instance has no active identity")
	}
	expectedURI := fmt.Sprintf("spiffe://%s/prod/plugins/%s/instances/%s", l.trustDomain, plugin, instanceID)
	if previous.URI != expectedURI {
		return issuedPluginIdentity{}, errors.New("plugin identity does not match the requested instance")
	}
	next, err := l.issueLocked(instanceID, plugin)
	if err != nil {
		return issuedPluginIdentity{}, err
	}
	l.revoked[previous.Serial] = struct{}{}
	l.identities[instanceID] = next
	return cloneIssuedIdentity(next), nil
}

func (l *certificateLifecycle) issueLocked(instanceID, plugin string) (issuedPluginIdentity, error) {
	key, err := ecdsa.GenerateKey(elliptic.P256(), rand.Reader)
	if err != nil {
		return issuedPluginIdentity{}, fmt.Errorf("generate plugin identity key: %w", err)
	}
	serialLimit := new(big.Int).Lsh(big.NewInt(1), 159)
	serial, err := rand.Int(rand.Reader, serialLimit)
	if err != nil {
		return issuedPluginIdentity{}, fmt.Errorf("generate certificate serial: %w", err)
	}
	if serial.Sign() == 0 {
		serial.SetInt64(1)
	}
	now := l.now()
	uri, _ := url.Parse(fmt.Sprintf("spiffe://%s/prod/plugins/%s/instances/%s", l.trustDomain, plugin, instanceID))
	template := &x509.Certificate{
		SerialNumber: serial,
		NotBefore:    now.Add(-30 * time.Second), NotAfter: now.Add(l.validity),
		KeyUsage:              x509.KeyUsageDigitalSignature,
		ExtKeyUsage:           []x509.ExtKeyUsage{x509.ExtKeyUsageServerAuth, x509.ExtKeyUsageClientAuth},
		URIs:                  []*url.URL{uri},
		BasicConstraintsValid: true,
	}
	der, err := x509.CreateCertificate(rand.Reader, template, l.issuer, &key.PublicKey, l.signer)
	if err != nil {
		return issuedPluginIdentity{}, fmt.Errorf("issue plugin identity certificate: %w", err)
	}
	identity := issuedPluginIdentity{
		URI: uri.String(), Serial: serial.Text(16), NotAfter: template.NotAfter,
		CertChain: [][]byte{der}, PrivateKey: key,
	}
	l.identities[instanceID] = identity
	return cloneIssuedIdentity(identity), nil
}

func (l *certificateLifecycle) revoke(instanceID string) error {
	l.mu.Lock()
	defer l.mu.Unlock()
	identity, exists := l.identities[instanceID]
	if !exists {
		return errors.New("plugin instance has no active identity")
	}
	l.revoked[identity.Serial] = struct{}{}
	delete(l.identities, instanceID)
	return nil
}

func (l *certificateLifecycle) isRevoked(cert *x509.Certificate) bool {
	if cert == nil || cert.SerialNumber == nil {
		return true
	}
	l.mu.RLock()
	defer l.mu.RUnlock()
	_, revoked := l.revoked[cert.SerialNumber.Text(16)]
	return revoked
}

func (l *certificateLifecycle) identity(instanceID string) (issuedPluginIdentity, bool) {
	l.mu.RLock()
	defer l.mu.RUnlock()
	identity, ok := l.identities[instanceID]
	if !ok {
		return issuedPluginIdentity{}, false
	}
	return cloneIssuedIdentity(identity), true
}

func cloneIssuedIdentity(identity issuedPluginIdentity) issuedPluginIdentity {
	clone := identity
	clone.CertChain = make([][]byte, len(identity.CertChain))
	for i := range identity.CertChain {
		clone.CertChain[i] = append([]byte(nil), identity.CertChain[i]...)
	}
	return clone
}
