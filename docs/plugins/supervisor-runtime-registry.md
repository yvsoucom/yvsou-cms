SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-FileContributor: Lican Huang
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

# Plugin Supervisor runtime registry

The active runtime registry is an in-memory snapshot owned by the Linux Go
Supervisor. There is no `instances.json` file, filesystem registry, or
Core-readable credential directory. Core queries the Supervisor over its
authenticated Linux abstract Unix socket.

## Registry contents

The registry contains only allowlisted, non-secret metadata:

- immutable instance ID;
- plugin slug;
- observed lifecycle status;
- authenticated heartbeat timestamp.

It never contains or returns endpoints, certificate paths, private keys, DSNs,
tokens, arbitrary executable paths, or caller-controlled command arguments.
The current read-only control API returns only this metadata.

A complete snapshot is validated before publication and swapped atomically.
Duplicate IDs, invalid slugs/statuses, missing heartbeat timestamps, and
snapshots exceeding 256 instances are rejected without changing the previous
accepted snapshot. A Supervisor restart begins with an empty registry.

## Trust and discovery boundary

The registry is a cache of verified actual runtime state, not desired state.
A database row, uploaded package, unit name, PID, or successful `systemctl`
query alone is not sufficient to make an instance routable.

A future reconciler should query only Supervisor-owned, fixed-prefix systemd
units through a small fixed-command status adapter. systemd remains responsible
for process supervision and sandboxing; the Supervisor does not duplicate
process discovery with a custom `/proc` verifier. A unit's active state or PID
is informational only. Before an instance can be routable, the Supervisor
must verify its unique mTLS identity against immutable instance metadata,
complete authenticated health checks in both directions, and accept only a
fresh authenticated heartbeat.

A process being alive, a unit being active, or a TCP port accepting connections
must never by itself produce `running`. Until the full identity, health, and
mTLS checks exist, activation remains blocked and no instance is made routable.

## Lifecycle manager foundation

A Supervisor-owned `PluginSupervisorManager` primitive now creates cryptographically random immutable instance IDs, calls only a compiled-in trusted backend for preparation and process start, retains the resulting process handle internally, and performs an exact-instance authenticated mTLS health probe. Its states are `Prepared -> Starting -> Healthy`; failures and stop operations are tracked separately. `Healthy` is not `Active`, does not publish an instance to the routable registry, and does not enable plugin traffic. Safe status views expose only the instance ID, plugin slug, phase, PID, and start time; endpoint and credential material remain private to the manager. Stopping a process is followed by instance-identity revocation, and a failed revocation does not transition the instance to Stopped.

This is an orchestration foundation with fake-backend tests, not a production launcher. No trusted backend is currently wired because the repository still lacks an approved package-to-systemd-unit contract and secure delivery of the per-instance server identity to the workload. The manager is not reachable through IPC, and lifecycle mutation operations remain rejected. Do not enable plugin activation.

## Reconciliation and publication

On startup and after every install, update, remove, restart, or recovery
operation, the Supervisor must perform a complete observation and rebuild the
in-memory snapshot. Periodic reconciliation must also detect unexpected
process exits and stale identities.

- Query only fixed-prefix units with a fixed systemctl executable and
  arguments, bounded output, a short timeout, and no shell.
- Treat command failures, malformed output, duplicate identities, unexpected
  units, and limit violations as failed reconciliation. Never publish a
  partial snapshot.
- Build and validate the entire candidate snapshot before the atomic registry
  swap.
- On update, verify and stage an immutable release, start it in isolation,
  verify instance identity and authenticated health, publish only after all
  checks pass, then retire the previous release.
- If update or recovery fails, retain or restore the previous healthy release
  and reconcile from actual observed state. Never reconstruct runtime state
  from desired state alone.
- Persist desired versions/configuration and protected identity material
  separately under Supervisor control. Core database values must never become
  root-level commands, arbitrary paths, or executable arguments.

## Current implementation status

Implemented: in-memory registry, atomic snapshot replacement, strict metadata
validation, authenticated read-only IPC, bounded request/response framing,
peer credential checks, and stale-heartbeat handling.

Not yet implemented: the small systemd status adapter and lifecycle
operations, signed package verification, durable desired-state reconciliation,
authenticated health probes and heartbeats, mTLS issuance/rotation/revocation,
and secure mTLS configuration delivery to Core.

Consequently, the current registry starts empty and remains empty until a
trusted reconciler can supply fully verified observations. Core's plugin
gateway intentionally fails closed. Do not enable EduPlugin or MoneyPlugin
runtime activation yet.
