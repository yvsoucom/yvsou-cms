// SPDX-FileCopyrightText: 2024-2026 Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

//go:build linux

package main

import (
	"context"
	"crypto/tls"
	"errors"
	"fmt"
	"time"
)

// runtimeHealthCandidate is produced only from a trusted runtime handle.
// Endpoint, identity, trust, and revocation state must come from Supervisor-owned state;
// neither may be accepted from plugin metadata or an unauthenticated report.
type runtimeHealthCandidate struct {
	Observed       instance
	Endpoint       string
	ClientIdentity tls.Certificate
	IssuerTrust    *issuerTrustSet
	Revocations    *durableRevocationStore
}

// reconcileRuntimeHealth checks every active runtime candidate before
// atomically publishing the observed snapshot. An active instance is reported
// as running/starting only after its per-instance mTLS identity and health
// response have both been verified. A failed probe downgrades that instance
// to failed; cancellation or invalid candidate metadata leaves the old
// registry snapshot untouched.
func reconcileRuntimeHealth(ctx context.Context, registry *runtimeRegistry, candidates []runtimeHealthCandidate) error {
	if ctx == nil {
		return errors.New("runtime reconciliation context is required")
	}
	if registry == nil {
		return errors.New("runtime registry is required")
	}
	if len(candidates) > 256 {
		return errors.New("runtime snapshot exceeds instance limit")
	}

	observed := make([]instance, 0, len(candidates))
	seen := make(map[string]struct{}, len(candidates))
	for _, candidate := range candidates {
		item := candidate.Observed
		if !idPattern.MatchString(item.InstanceID) || !pluginPattern.MatchString(item.Plugin) ||
			!validStatus(item.Status) || item.HeartbeatAt <= 0 {
			return errors.New("runtime candidate metadata is invalid")
		}
		if _, exists := seen[item.InstanceID]; exists {
			return errors.New("runtime snapshot contains duplicate instance IDs")
		}
		seen[item.InstanceID] = struct{}{}

		if item.Status == "running" || item.Status == "starting" {
			if err := ctx.Err(); err != nil {
				return err
			}
			if candidate.IssuerTrust == nil || candidate.Revocations == nil ||
				len(candidate.ClientIdentity.Certificate) == 0 || candidate.ClientIdentity.PrivateKey == nil {
				return errors.New("runtime candidate requires a local Core identity, issuer trust, and durable revocation state")
			}
			expectedServerURI := fmt.Sprintf(
				"spiffe://%s/prod/plugins/%s/instances/%s",
				candidate.IssuerTrust.trustDomain, item.Plugin, item.InstanceID,
			)
			clientTLS, err := newMTLSClientConfigWithIssuerTrustAndDurableRevocations(
				candidate.ClientIdentity, candidate.IssuerTrust, expectedServerURI, candidate.Revocations,
			)
			if err != nil {
				return fmt.Errorf("build instance-bound mTLS health identity: %w", err)
			}
			if err := checkMTLSHealth(ctx, candidate.Endpoint, clientTLS, item.InstanceID); err != nil {
				if ctxErr := ctx.Err(); ctxErr != nil {
					return ctxErr
				}
				item.Status = "failed"
			} else {
				// This timestamp represents a successful authenticated health
				// observation, not merely a process-manager status report.
				item.HeartbeatAt = time.Now().Unix()
			}
		}
		observed = append(observed, item)
	}
	if err := ctx.Err(); err != nil {
		return err
	}
	return registry.rebuild(observed)
}
