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
- The selected Process Driver identity model is systemd `DynamicUser=yes`.
  Container drivers use their own user-namespace/container identity controls;
  systemd `DynamicUser` is not a container-engine setting. These are
  architecture decisions, not implemented launchers or proof of isolation.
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

## Runtime identity and isolation models (planned)

### systemd Process Driver

The default lightweight Process Driver will use a dedicated system service unit
per plugin with `DynamicUser=yes`. systemd allocates a transient unprivileged
UID/GID for the service lifetime. The supervisor will not create permanent
plugin users or groups or edit `/etc/passwd` or `/etc/group`. Persistent data
must use systemd-managed `StateDirectory=`; disposable files use
`RuntimeDirectory=`. Never leave persistent plugin data in arbitrary paths
owned only by a recyclable numeric UID.

The eventual fixed unit template must use systemd-managed directories:
- `RuntimeDirectory=` only for disposable runtime files, removed at stop.
- `StateDirectory=` for plugin-owned persistent state, protected against
  dynamic UID reuse.
- `CacheDirectory=` and `LogsDirectory=` only when required.

Plugin code and runtime assets must be staged read-only outside writable state.
Do not grant arbitrary `ReadWritePaths=`, `BindPaths=`, host directory mounts,
or directory file descriptors. Do not expose Core files, Core secrets, host
control sockets, container sockets, or unrelated plugin data.

`DynamicUser=yes` implies important systemd protections, including
`NoNewPrivileges=`, `RestrictSUIDSGID=`, `ProtectSystem=strict`,
`ProtectHome=read-only`, and a disconnected private temporary directory.
These defaults are useful but are not a complete sandbox. The final fixed unit
policy must additionally enforce and verify filesystem visibility, private
devices, kernel/control-group protections, process visibility, syscall and
address-family restrictions, explicit network policy, CPU/memory/process/file
descriptor limits, and service hardening appropriate to the supported
systemd version.

The supervisor must verify that the system manager actually accepted the
required unit properties and that the resulting service has the expected
identity, cgroup limits, mounts, and restrictions. A successful `systemd-run`
or a reported `DynamicUser=yes` setting alone is not proof of isolation.

The current read-only probe checks only that systemd is present and that the
cgroup v2 root advertises the CPU, memory, and pids controllers. It does not
verify controller delegation to the eventual plugin unit/slice, effective
resource limits, systemd property support, namespace setup, or sandbox policy.
Its `Ready` result means only that these preliminary host prerequisites were
observed; it must never be used as permission to provision or activate a plugin.

### Podman and Docker drivers

`DynamicUser=yes` is not a Podman or Docker option and must not be described as
one. Container engines provide separate identity mechanisms. Prefer rootless
Podman or rootless Docker where the deployment supports them. The driver must
verify the effective user-namespace/UID mapping and container configuration;
rootless mode alone is not proof of a complete sandbox. If a rootful engine is
used, require a separately hardened, administrator-managed launch policy and
never expose its control socket to Core or plugin workloads.

All container launches must use approved immutable images and fixed launch
profiles. Require a non-root container user where supported, drop unnecessary
capabilities, prohibit privileged mode and host PID/network namespaces, use
read-only root filesystems and narrowly scoped writable volumes, apply
cgroup/resource limits, and enforce explicit network and syscall policy. Never
mount Core files/secrets, another plugin's data, or the engine socket.

These are architecture decisions only. No systemd unit is created or launched
by the current supervisor, and no host account files are modified. Activation
remains blocked until the fixed launcher and its host-level verification tests
exist.

## Not production-ready

This daemon does not implement registered-plugin authorization, durable
deployment generations, idempotency records, challenge consumption, package
staging, a Process Driver launcher, runtime identity policy, systemd
unit policy, filesystem or network isolation, database credential delivery,
plugin migration execution, or the Core-side socket transport. The capability
probe is necessary but not sufficient proof of isolation.

Do not expose it as a working plugin supervisor and do not enable plugin
activation. The Core must continue binding `PluginSupervisorClient` to
`UnavailablePluginSupervisorClient` until every security and integration gate
has passed.
