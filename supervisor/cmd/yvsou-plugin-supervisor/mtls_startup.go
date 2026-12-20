// SPDX-FileCopyrightText: 2024-2026 Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

//go:build linux

package main

import (
	"errors"
	"fmt"
	"os"
	"path/filepath"
	"time"
)

// loadOrCreateDurableIssuerState restores the committed rotation snapshot before
// returning. Initial identity creation is allowed only when the snapshot is
// absent; an existing but invalid snapshot is always a hard error.
func loadOrCreateDurableIssuerState(directory, trustDomain string, expectedUID uint32, now time.Time) (*issuerTrustSet, *durableIssuerRotationStore, error) {
	store, err := loadDurableIssuerRotationStore(directory, expectedUID)
	if err != nil {
		return nil, nil, err
	}
	exists, err := secureIssuerFileExists(store.path, expectedUID)
	if err != nil {
		return nil, nil, fmt.Errorf("inspect durable issuer snapshot: %w", err)
	}
	if exists {
		set, err := store.load(trustDomain, now)
		if err != nil {
			return nil, nil, err
		}
		return set, store, nil
	}

	certificate, signer, err := loadOrCreateTrustedIssuer(directory, trustDomain, expectedUID, now)
	if err != nil {
		return nil, nil, fmt.Errorf("load initial trusted issuer: %w", err)
	}
	set, err := newIssuerTrustSet(trustDomain, certificate, signer)
	if err != nil {
		return nil, nil, fmt.Errorf("initialize issuer trust set: %w", err)
	}
	set.now = func() time.Time { return now }
	if err := store.save(set); err != nil {
		return nil, nil, fmt.Errorf("persist initial issuer snapshot: %w", err)
	}
	return set, store, nil
}

// loadSupervisorPKI restores issuer rotation state and the durable revocation
// denylist from one protected directory. Any missing, corrupt, or inaccessible
// state aborts startup rather than weakening peer verification.
func loadSupervisorPKI(directory, trustDomain string, expectedUID uint32, now time.Time) (*issuerTrustSet, *durableIssuerRotationStore, *durableRevocationStore, error) {
	if directory == "" || !filepath.IsAbs(directory) || filepath.Clean(directory) != directory {
		return nil, nil, nil, errors.New("PKI state directory must be an absolute, clean path")
	}
	set, rotation, err := loadOrCreateDurableIssuerState(directory, trustDomain, expectedUID, now)
	if err != nil {
		return nil, nil, nil, err
	}
	revocations, err := loadDurableRevocationStore(directory, expectedUID, now)
	if err != nil {
		return nil, nil, nil, fmt.Errorf("load durable revocation state: %w", err)
	}
	return set, rotation, revocations, nil
}

var _ = os.ErrNotExist
