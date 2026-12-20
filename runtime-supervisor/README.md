<!--
SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
-->

# YVSOU Linux plugin supervisor

This is a separately installed host service, not a Laravel package. It must run
outside the Core application tree and communicate only over a local Unix-domain
socket. It is an early, fail-closed protocol boundary, **not a plugin runtime**.

## Current behavior

- Accepts only Unix socket clients whose kernel-reported peer UID exactly
  matches the administrator-supplied `--core-uid`.
- Uses a root-owned Ed25519 signing key with restrictive file permissions.
- Uses a 4-byte big-endian length prefix and a 64 KiB maximum JSON frame.
- Rejects unknown JSON fields, malformed common identifiers, unsupported
  operations, invalid operation-specific fields, and trailing JSON values.
- Signs correlated protocol-v1 responses.
- Returns `not_found` for `inspect`; returns `unavailable` for every other
  operation. It does not create, start, stop, delete, or route workloads.

## Not production-ready

This daemon deliberately does not implement duplicate-object-key rejection,
persistent idempotency, registered-plugin authorization, generation state,
challenge consumption, runtime identity, package staging, OS sandboxing,
systemd/cgroup policy, network isolation, database credential delivery,
migration execution, or the Core-side socket transport. Do not expose it as a
working plugin supervisor and do not enable plugin activation.

The next implementation gates are:
1. closed-schema protocol tests and adversarial transport tests;
2. administrator-managed plugin registration and durable generation/idempotency
   state;
3. a narrow local Process Driver using fixed launch profiles, dedicated OS
   identities, systemd/cgroup limits, filesystem restrictions and egress policy;
4. protected credential delivery and isolated migration runner;
5. Core transport, signature/correlation verification and one-time challenge
   consumption integration;
6. adversarial integration tests proving isolation and fail-closed recovery.

The Core must continue binding `PluginSupervisorClient` to
`UnavailablePluginSupervisorClient` until all gates pass.
