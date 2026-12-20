<!--
SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
-->

# YVSOU Linux plugin supervisor

This is a separately installed host service, not a Laravel package. It runs
outside the Core application tree and communicates only over a local Unix
socket. It is an early, fail-closed control boundary, **not a plugin runtime**.

## Current implementation

- Requires root execution for host control-plane ownership; Core's web worker
  receives no root privileges.
- Requires explicit Core UID and socket group GID at startup.
- Accepts only Unix socket clients whose kernel-reported peer UID exactly
  matches the configured Core UID and primary GID.
- Uses a root-owned Ed25519 signing key with restrictive file permissions.
- Persists a stable supervisor instance ID in a pre-created, root-owned,
  non-group/world-writable state directory. Identity files must be regular,
  mode 0600, root-owned, and have one hard link.
- Uses a 4-byte big-endian length prefix and a 64 KiB maximum JSON frame.
- Rejects duplicate JSON keys, unknown JSON fields, trailing JSON values,
  malformed identifiers, unsupported operations, and invalid operation fields.
- Signs correlated protocol-v1 responses.
- Includes a read-only Process Driver preflight for systemd and cgroup v2
  cpu, memory, and pids controllers. This probe does not change host
  configuration or launch a process.
- Returns `not_found` for `inspect`; returns `unavailable` for every
  state-changing or health operation. No workload is provisioned, started,
  stopped, deleted, or routed.

Example invocation (after the administrator creates and secures all paths):

```sh
yvsou-supervisor \
  --socket /run/yvsou-plugin-supervisor/control.sock \
  --core-uid NUMERIC_CORE_UID \
  --core-gid NUMERIC_SOCKET_GROUP_GID \
  --signing-key /etc/yvsou/plugin-supervisor/signing-key \
  --state-dir /var/lib/yvsou-plugin-supervisor
```

The state directory and socket parent must already exist, be root-owned, and
not be group/world writable. The socket is assigned to the configured group
with mode 0660. The Core process must use the configured primary GID; the Core
service account should receive only the socket group access.

## Plugin OS identity planning (not provisioning)

The supervisor now contains a pure identity planner for administrator-reserved
numeric UID/GID ranges. It validates plugin identifiers, range boundaries,
persisted assignment uniqueness, host-account conflicts, and exhaustion. It
reuses a valid persisted assignment and never chooses IDs outside the
configured ranges.

This is planning logic only. It does **not** edit `/etc/passwd` or
`/etc/group`, create accounts, set passwords, create home directories, or
invoke `useradd`/shell commands. It is not yet connected to the request
protocol or a durable registry. Before use, a privileged provisioner must
atomically persist assignments and re-check host account databases while
excluding only accounts it can prove are supervisor-managed. Plugin accounts
must have no login shell, no usable password, no home directory, and no
supplementary groups; those host changes are not implemented here.

A numeric UID/GID assignment by itself is not a sandbox and does not authorize
a workload launch.

## Not production-ready

This daemon does not implement registered-plugin authorization, durable
deployment generations, idempotency records, challenge consumption, package
staging, a Process Driver launcher, dedicated plugin OS identities, systemd
unit policy, filesystem or network isolation, database credential delivery,
plugin migration execution, or the Core-side socket transport. The capability
probe is necessary but not sufficient proof of isolation.

Do not expose it as a working plugin supervisor and do not enable plugin
activation. The Core must continue binding `PluginSupervisorClient` to
`UnavailablePluginSupervisorClient` until every security and integration gate
has passed.
