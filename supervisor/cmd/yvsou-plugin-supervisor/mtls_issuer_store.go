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
	"crypto/x509/pkix"
	"encoding/pem"
	"errors"
	"fmt"
	"io"
	"math/big"
	"net/url"
	"os"
	"path/filepath"
	"strings"
	"syscall"
	"time"
)

const (
	issuerCertificateFile = "issuer.crt"
	issuerPrivateKeyFile  = "issuer.key"
	issuerValidity        = 10 * 365 * 24 * time.Hour
)

// loadOrCreateTrustedIssuer loads a durable root-owned issuer or creates it
// once. The private key is unencrypted PKCS#8 PEM, protected by a private
// directory and file permissions; callers must pass the service's expected
// UID (0 in production). This is not protection against host/root compromise.
func loadOrCreateTrustedIssuer(directory, trustDomain string, expectedUID uint32, now time.Time) (*x509.Certificate, crypto.Signer, error) {
	if !validTrustDomain(trustDomain) {
		return nil, nil, errors.New("SPIFFE trust domain is invalid")
	}
	if directory == "" || !filepath.IsAbs(directory) || filepath.Clean(directory) != directory {
		return nil, nil, errors.New("issuer directory must be an absolute, clean path")
	}
	if err := ensurePrivateIssuerDirectory(directory, expectedUID); err != nil {
		return nil, nil, err
	}
	certPath := filepath.Join(directory, issuerCertificateFile)
	keyPath := filepath.Join(directory, issuerPrivateKeyFile)
	certExists, err := secureIssuerFileExists(certPath, expectedUID)
	if err != nil {
		return nil, nil, err
	}
	keyExists, err := secureIssuerFileExists(keyPath, expectedUID)
	if err != nil {
		return nil, nil, err
	}
	if certExists != keyExists {
		return nil, nil, errors.New("issuer certificate and key must either both exist or both be absent")
	}
	if !certExists {
		certPEM, keyPEM, err := createTrustedIssuer(trustDomain, now)
		if err != nil {
			return nil, nil, err
		}
		if err := writeIssuerFileExclusive(keyPath, keyPEM); err != nil {
			return nil, nil, fmt.Errorf("persist issuer private key: %w", err)
		}
		if err := writeIssuerFileExclusive(certPath, certPEM); err != nil {
			return nil, nil, fmt.Errorf("persist issuer certificate: %w", err)
		}
	}
	certPEM, err := readSecureIssuerFile(certPath, expectedUID)
	if err != nil {
		return nil, nil, fmt.Errorf("read issuer certificate: %w", err)
	}
	keyPEM, err := readSecureIssuerFile(keyPath, expectedUID)
	if err != nil {
		return nil, nil, fmt.Errorf("read issuer private key: %w", err)
	}
	certBlock, rest := pem.Decode(certPEM)
	if certBlock == nil || certBlock.Type != "CERTIFICATE" || len(strings.TrimSpace(string(rest))) != 0 {
		return nil, nil, errors.New("issuer certificate PEM is invalid")
	}
	cert, err := x509.ParseCertificate(certBlock.Bytes)
	if err != nil {
		return nil, nil, fmt.Errorf("parse issuer certificate: %w", err)
	}
	keyBlock, rest := pem.Decode(keyPEM)
	if keyBlock == nil || keyBlock.Type != "PRIVATE KEY" || len(strings.TrimSpace(string(rest))) != 0 {
		return nil, nil, errors.New("issuer private key PEM is invalid")
	}
	parsedKey, err := x509.ParsePKCS8PrivateKey(keyBlock.Bytes)
	if err != nil {
		return nil, nil, fmt.Errorf("parse issuer private key: %w", err)
	}
	signer, ok := parsedKey.(crypto.Signer)
	if !ok {
		return nil, nil, errors.New("issuer private key is not a supported signing key")
	}
	if !cert.IsCA || !cert.BasicConstraintsValid ||
		cert.KeyUsage&x509.KeyUsageCertSign == 0 || cert.KeyUsage&x509.KeyUsageCRLSign == 0 {
		return nil, nil, errors.New("persisted issuer is not authorized for CA and CRL signing")
	}
	if !publicKeysEqual(cert.PublicKey, signer.Public()) {
		return nil, nil, errors.New("persisted issuer certificate and private key do not match")
	}
	expectedURI := "spiffe://" + trustDomain
	if len(cert.URIs) != 1 || cert.URIs[0].String() != expectedURI {
		return nil, nil, errors.New("persisted issuer belongs to a different SPIFFE trust domain")
	}
	if now.Before(cert.NotBefore) || !now.Before(cert.NotAfter) {
		return nil, nil, errors.New("persisted issuer is not currently valid")
	}
	return cert, signer, nil
}

func validTrustDomain(domain string) bool {
	if domain == "" || strings.ContainsAny(domain, "/:@?#") {
		return false
	}
	parsed, err := url.Parse("spiffe://" + domain)
	return err == nil && parsed.Scheme == "spiffe" && parsed.Host == domain &&
		parsed.Path == "" && parsed.User == nil && parsed.RawQuery == "" && parsed.Fragment == ""
}

func createTrustedIssuer(trustDomain string, now time.Time) ([]byte, []byte, error) {
	key, err := ecdsa.GenerateKey(elliptic.P256(), rand.Reader)
	if err != nil {
		return nil, nil, fmt.Errorf("generate trusted issuer key: %w", err)
	}
	serialLimit := new(big.Int).Lsh(big.NewInt(1), 159)
	serial, err := rand.Int(rand.Reader, serialLimit)
	if err != nil {
		return nil, nil, fmt.Errorf("generate trusted issuer serial: %w", err)
	}
	if serial.Sign() == 0 {
		serial.SetInt64(1)
	}
	uri, _ := url.Parse("spiffe://" + trustDomain)
	template := &x509.Certificate{
		SerialNumber: serial,
		Subject:      pkix.Name{CommonName: trustDomain},
		NotBefore:    now.Add(-time.Minute),
		NotAfter:     now.Add(issuerValidity),
		KeyUsage:     x509.KeyUsageCertSign | x509.KeyUsageCRLSign | x509.KeyUsageDigitalSignature,
		IsCA:         true, BasicConstraintsValid: true, MaxPathLen: 0, MaxPathLenZero: true,
		URIs: []*url.URL{uri},
	}
	der, err := x509.CreateCertificate(rand.Reader, template, template, &key.PublicKey, key)
	if err != nil {
		return nil, nil, fmt.Errorf("create trusted issuer certificate: %w", err)
	}
	keyDER, err := x509.MarshalPKCS8PrivateKey(key)
	if err != nil {
		return nil, nil, fmt.Errorf("encode trusted issuer private key: %w", err)
	}
	return pem.EncodeToMemory(&pem.Block{Type: "CERTIFICATE", Bytes: der}),
		pem.EncodeToMemory(&pem.Block{Type: "PRIVATE KEY", Bytes: keyDER}), nil
}

func ensurePrivateIssuerDirectory(directory string, expectedUID uint32) error {
	info, err := os.Lstat(directory)
	if errors.Is(err, os.ErrNotExist) {
		if err := os.Mkdir(directory, 0700); err != nil && !errors.Is(err, os.ErrExist) {
			return fmt.Errorf("create issuer directory: %w", err)
		}
		info, err = os.Lstat(directory)
	}
	if err != nil {
		return fmt.Errorf("inspect issuer directory: %w", err)
	}
	if !info.IsDir() || info.Mode()&os.ModeSymlink != 0 || info.Mode().Perm()&0077 != 0 {
		return errors.New("issuer directory must be a real directory with no group or world permissions")
	}
	if !ownedByUID(info, expectedUID) {
		return errors.New("issuer directory owner does not match the configured service UID")
	}
	return nil
}

func secureIssuerFileExists(path string, expectedUID uint32) (bool, error) {
	info, err := os.Lstat(path)
	if errors.Is(err, os.ErrNotExist) {
		return false, nil
	}
	if err != nil {
		return false, fmt.Errorf("inspect issuer file: %w", err)
	}
	if !info.Mode().IsRegular() || info.Mode()&os.ModeSymlink != 0 ||
		info.Mode().Perm() != 0600 || !ownedByUID(info, expectedUID) {
		return false, errors.New("issuer files must be regular, service-owned files with mode 0600")
	}
	return true, nil
}

func readSecureIssuerFile(path string, expectedUID uint32) ([]byte, error) {
	fd, err := syscall.Open(path, syscall.O_RDONLY|syscall.O_NOFOLLOW|syscall.O_CLOEXEC, 0)
	if err != nil {
		return nil, err
	}
	file := os.NewFile(uintptr(fd), path)
	defer file.Close()
	info, err := file.Stat()
	if err != nil {
		return nil, err
	}
	if !info.Mode().IsRegular() || info.Mode().Perm() != 0600 || !ownedByUID(info, expectedUID) {
		return nil, errors.New("issuer files must be regular, service-owned files with mode 0600")
	}
	data := make([]byte, 64*1024+1)
	n, err := file.Read(data)
	if err != nil && !errors.Is(err, io.EOF) {
		return nil, err
	}
	data = data[:n]
	if len(data) == 0 || len(data) > 64*1024 {
		return nil, errors.New("issuer file has an invalid size")
	}
	return data, nil
}

func writeIssuerFileExclusive(path string, data []byte) error {
	file, err := os.OpenFile(path, os.O_WRONLY|os.O_CREATE|os.O_EXCL|syscall.O_NOFOLLOW, 0600)
	if err != nil {
		return err
	}
	defer file.Close()
	if _, err := file.Write(data); err != nil {
		return err
	}
	if err := file.Sync(); err != nil {
		return err
	}
	return nil
}

func ownedByUID(info os.FileInfo, expectedUID uint32) bool {
	stat, ok := info.Sys().(*syscall.Stat_t)
	return ok && stat.Uid == expectedUID
}
