// SPDX-FileCopyrightText: 2024-2026 Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

//go:build linux

package main

import (
	"context"
	"crypto/x509"
	"errors"
	"fmt"
	"time"
)

// runtimeHealthCandidate is produced only from a trusted runtime handle.
// Endpoint and instance secret must come from Supervisor-owned state, never
// plugin metadata or an unauthenticated runtime report.
type runtimeHealthCandidate struct {
	Observed       instance
	Endpoint       string
	InstanceSecret string
	RootCAs        *x509.CertPool
}

// reconcileRuntimeHealth checks every active runtime candidate before
// atomically publishing the observed snapshot. An active instance is reported
// as running/starting only after its per-instance bearer identity and health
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
			if !instanceSecretPattern.MatchString(candidate.InstanceSecret) {
				return errors.New("runtime candidate requires a valid per-instance bearer secret")
			}

			if err := checkBearerHealth(ctx, candidate.Endpoint, item.InstanceID, candidate.InstanceSecret, candidate.RootCAs); err != nil {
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
