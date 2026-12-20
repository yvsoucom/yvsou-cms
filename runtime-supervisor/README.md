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
  non-group/world-writable state directory. Identity files are opened without
  following symlinks, then validated through the opened descriptor as regular,
  mode 0600, root-owned, and single-link files. Creation fsyncs both the file
  and the containing directory.
- Opens an exclusive root-owned durable operation journal at startup. It uses a
  process-wide file lock, strict file ownership/mode checks, atomic replacement
  with file and directory fsync, semantic request digests, persisted operation
  intents, idempotency conflict detection, and monotonic per-plugin generations.
  Every state-changing request is now journaled before a response. The journal
  binds retries to the exact semantic request (including encrypted credential
  envelope bytes), rejects stale generations and conflicting credential-version
  reuse, and commits generation/credential state only after an explicit `ok`
  completion. Current handlers record `unavailable` and perform no host side
  effects; no mutation is acknowledged as successful.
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
  --credential-key /etc/yvsou/plugin-supervisor/credential-x25519-key \
  --credential-key-id credential-2026 \
  --state-dir /var/lib/yvsou-plugin-supervisor
```

When optional X25519 keys are provisioned, the administrator can configure up to four overlapping key paths and matching key IDs as comma-separated values with `--credential-key` and `--credential-key-id`. Export their public halves for out-of-band Core pinning with `--print-credential-public-key`; the command prints each key ID and unpadded base64url public key, then exits without starting the socket. Keep the active and next keys available during an administrator-controlled rotation, and remove the retired key only after all credentials and deployments have migrated. Private keys remain root-owned and are never printed. Core now has an opt-in signed Unix-socket client and an orchestration service that sends only RFC 9180 HPKE envelopes. The Go daemon validates and journals encrypted credential requests but returns `unavailable` until a protected credential broker and real workload driver are installed. No plaintext credential is accepted on the socket or persisted in the operation journal.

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

## Protocol verification contract (planned)

The current request decoder accepts only protocol version 1, exact JSON field
spellings, unique object keys, known fields, correctly typed non-null values,
and a single JSON value. Frames are length-prefixed, non-empty, and limited to
64 KiB. The server applies a three-second connection deadline and limits
concurrent connections. A malformed or unauthenticated request receives no
response; clients must treat EOF/timeout as an unavailable supervisor, never
as success.

Protocol-v1 responses are signed with Ed25519. The signature input is the
UTF-8 byte sequence of the compact JSON encoding of the response object with
the `signature` member omitted. Go's JSON encoder sorts map keys; all protocol
field names and values are constrained to known schema values. The verifier
must validate the exact protocol version, pinned `key_id`, signature encoding
and length, signature, request ID correlation, plugin ID, generation, package
digest, and supervisor instance ID before using any response field. A valid
signature proves origin/integrity only; it does not make `unavailable`,
`not_found`, or any other status equivalent to a healthy runtime.

Key rotation must be an administrator-controlled trust update: distribute and
pin the next public key out of band before switching the supervisor key ID.
Never trust a public key or key ID merely because the response supplied it.
The current protocol has no automatic key discovery or rotation handshake.

## systemd unit verification contract (planned)

The process launcher must use a fixed, versioned unit template. Plugin
manifests and Core requests may select only an administrator-approved runtime
profile; they cannot supply unit directives, systemd properties, command-line
flags, environment variables, host paths, or arbitrary executable paths.

Before a plugin can be marked provisioned, the supervisor must inspect the
effective unit properties from the system manager and the actual cgroup
filesystem. The verification contract must cover at least:

- Identity: `DynamicUser=yes`; no configured static `User=`/`Group=` identity
  that overrides the dynamic allocation; expected system service and unit
  identity.
- Storage: exact `StateDirectory=` and `RuntimeDirectory=` names; code and
  runtime assets read-only; only declared plugin-owned writable paths.
- Filesystem and host visibility: `ProtectSystem=strict`, `ProtectHome=read-only`,
  `PrivateTmp=yes`, `PrivateDevices=yes`, no host directory or control-socket
  mounts, and the approved namespace/mount policy.
- Kernel and process isolation: `ProtectKernelTunables=yes`,
  `ProtectKernelModules=yes`, `ProtectControlGroups=yes`, restrictive
  `ProtectProc=`/`ProcSubset=` settings where supported, and no unnecessary
  capabilities or privilege escalation.
- Syscalls and networking: fixed `SystemCallFilter=`,
  `RestrictAddressFamilies=`, and explicit egress policy. Do not infer network
  isolation merely from a private network namespace or a successful unit start.
- Resources and lifecycle: effective CPU/memory/task/file-descriptor limits,
  expected cgroup placement and controller delegation, `KillMode=control-group`,
  and no unexpected `Delegate=yes`.

The exact property set must be versioned and tested against every supported
systemd baseline. Unsupported mandatory properties, missing controllers,
unexpected effective values, or inability to inspect the actual cgroup state
must fail closed. Verification must compare effective values to a policy
manifest generated by Core-owned supervisor code, not to values echoed from
the plugin request. A successful `systemd-run`, unit activation, or `systemctl
show` command exit status alone is insufficient.

This verification contract is not implemented. The current supervisor must
not create units, start workloads, or report a plugin healthy.


## Durable deployment state and idempotency contract (planned)

The current daemon persists only its supervisor instance ID. It does **not**
persist deployment generations, mutation outcomes, idempotency keys, or
verification challenges. UUID validation in the request decoder is input
validation only; it is not replay protection or an idempotency implementation.
All mutations therefore remain `unavailable`.

Before any mutation is implemented, the supervisor needs a root-owned,
single-writer durable journal with these invariants:

- Scope every idempotency record to the Core installation identity, plugin ID,
  deployment generation, and operation. Store a digest of the canonical
  semantic request (including package and manifest digests and relevant
  credential version); exclude transport-only request IDs. Reusing a key with
  the same semantic digest returns the recorded outcome. Reusing it with a
  different digest is a hard conflict.
- Persist an operation intent before the first external side effect, and
  persist its terminal outcome only after verifying the resulting host state.
  A crash leaving an intent in progress must trigger reconciliation against
  the actual unit/container, cgroup, staged package, and generation state.
  Never blindly repeat a side effect merely because the client timed out.
- Maintain a durable highest-accepted generation per plugin. Reject lower
  generations. A generation already bound to a different package or manifest
  digest is a conflict. Advancing a generation must be an explicit serialized
  transition; do not let a request silently replace a running deployment.
- Serialize all state transitions for a plugin and enforce a single supervisor
  writer (for example, an exclusive process lock plus transactional storage).
  Atomic file replacement, if used, must include file fsync, rename, and
  parent-directory fsync; SQLite, if used, must have explicit durability and
  locking settings. State files and directories must be root-owned and
  inaccessible to Core and plugin workloads.
- Treat `stop` as repeatable only after inspecting and confirming the actual
  runtime is stopped. `remove_code` may remove only the exact code generation
  named by the request after it is stopped and verified. It must never delete
  plugin databases, persistent state, backups, or credentials. Data destruction
  requires a separate, explicit administrator-authorized lifecycle operation.
- Challenge verification must use a durable one-time challenge ledger. Store
  only a cryptographic hash of the challenge, bind it to plugin, generation,
  and credential version, and atomically consume it so concurrent/replayed
  verification cannot succeed twice.
- Define bounded retention and compaction without deleting records while a
  request can still be replayed. Core and supervisor must share a documented
  retry horizon; requests outside that horizon must fail closed rather than
  be treated as new operations.

The journal format, migration/versioning strategy, crash-recovery algorithm,
and Core retry contract must be implemented and tested together before any
operation can return success. Until then, the protocol's mutating operations
must remain unavailable and Core plugin activation must remain blocked.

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
