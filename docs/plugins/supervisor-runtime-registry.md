SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-FileContributor: Lican Huang
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

# Plugin Supervisor runtime registry

The active runtime registry is an in-memory snapshot owned by the Linux Go
Supervisor. There is no file-backed active-state source of truth. Core queries
the Supervisor over its authenticated Linux abstract Unix socket.

## Registry contents

The registry contains only allowlisted, non-secret metadata:

- immutable instance ID;
- plugin slug;
- observed lifecycle status;
- authenticated heartbeat timestamp.

It never contains or returns endpoints, bearer secrets, credential hashes,
private keys, DSNs, arbitrary executable paths, or caller-controlled command
arguments. The current read-only control API returns only this metadata.

A complete snapshot is validated before publication and swapped atomically.
Duplicate IDs, invalid slugs/statuses, missing heartbeat timestamps, and
snapshots exceeding 256 instances are rejected without changing the previous
accepted snapshot. A Supervisor restart begins with an empty registry.

## Trust and discovery boundary

The registry is a cache of verified actual runtime state, not desired state.
A database row, uploaded package, unit name, PID, or successful systemd query
alone is not sufficient to make an instance routable.

Before an instance can be routable, the Supervisor must verify its HTTPS
endpoint using normal server certificate and hostname verification, perform
an instance-secret-authenticated health check, and accept only a fresh
heartbeat. Client certificates are not used.

## Lifecycle manager foundation

The Supervisor-owned manager creates cryptographically random immutable
instance IDs, calls only a compiled-in trusted backend for preparation and
process start, retains the resulting process handle internally, and performs
an HTTPS health check authenticated by the exact instance bearer secret.
Its states are `Prepared -> Starting -> Healthy`. `Healthy` is not `Active`,
does not publish an instance to the routable registry, and does not enable
plugin traffic.

The runtime launch specification now carries an instance secret, but the
production backend is not yet wired to securely persist it or deliver it to
the workload. The manager is not reachable through lifecycle IPC. Do not
enable plugin activation.

## Reconciliation and publication

- Query only fixed-prefix units with a fixed systemctl executable and
  arguments, bounded output, a short timeout, and no shell.
- Treat command failures, malformed output, duplicate identities, unexpected
  units, and limit violations as failed reconciliation. Never publish a
  partial snapshot.
- Build and validate the entire candidate snapshot before the atomic registry
  swap.
- On update, verify and stage an immutable release, start it in isolation,
  verify the instance bearer identity and authenticated health, publish only
  after all checks pass, then retire the previous release.
- If update or recovery fails, retain or restore the previous healthy release
  and reconcile from actual observed state. Never reconstruct runtime state
  from desired state alone.
- Persist desired versions/configuration and protected credential material
  separately under Supervisor control. Core database values must never become
  root-level commands, arbitrary paths, or executable arguments.

## Current implementation status

Implemented: in-memory registry, atomic snapshot replacement, strict metadata
validation, authenticated read-only IPC, bounded request/response framing,
peer credential checks, stale-heartbeat handling, bearer-authenticated health
probe primitive, and fake-backend lifecycle tests.

Not yet implemented: trusted production backend, secure instance-secret
persistence/delivery, secret retrieval IPC, lifecycle mutation operations,
durable desired-state reconciliation, and end-to-end Core/plugin credential
handoff. Core's gateway and plugin activation intentionally remain
fail-closed.
