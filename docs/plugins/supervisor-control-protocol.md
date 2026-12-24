SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-FileContributor: Lican Huang
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

# Host Plugin Supervisor control protocol

## Status and implementation boundary

This document describes the implemented read-only IPC boundary and the planned
lifecycle API. It does not authorize plugin activation. The Supervisor is a
separate Linux Go service; it never runs inside Laravel, PHP-FPM, a queue
worker, or a plugin workload. It never executes shell commands or accepts
caller-supplied executable paths or arguments.

The current implementation supports only authenticated `list` and `status`
requests. No custom systemd observer or `/proc` process verifier is included.
systemd remains responsible for starting, stopping, restarting, sandboxing,
and reporting basic unit state. A minimal fixed-command status adapter is now
implemented but not wired into the control server; it queries one trusted
instance-derived unit and returns only basic status rather than duplicating
systemd's process supervision. Unit state or PID is informational only and
never proves plugin identity or readiness.

A reusable TLS 1.3 identity-verification primitive is implemented. It validates
the peer certificate chain against an explicitly supplied trust pool, enforces
the expected client/server EKU, and requires the exact single URI SAN selected
from trusted instance state. Client and server config builders use this
verifier for both directions. This primitive is not yet wired to a listener,
health-check endpoint, certificate issuer, or runtime lifecycle; it does not
make any plugin routable. Trusted runtime reconciliation, lifecycle mutation,
package verification, systemd provisioning, certificate issuance, complete
authenticated health checks, and secure credential delivery remain
unimplemented. Plugins remain inactive until the activation gate below is
satisfied.

## Control socket and peer authentication

- Linux abstract Unix socket: `@yvsou-plugin-supervisor-control`.
- The leading `@` is Go's abstract-namespace notation; PHP connects using a
  leading NUL byte in the Linux socket address. No filesystem socket, path,
  directory, mode, or ACL is involved.
- The socket name is public and is not authentication.
- Supervisor checks `SO_PEERCRED` on every accepted connection and permits
  only the exact configured Core UID and GID.
- Core checks `SO_PEERCRED` immediately after connecting and requires the
  server UID to be root before sending any request. This protects against a
  rogue local process pre-binding the abstract name.
- Plugin workloads and unrelated services must not run under the Core UID/GID.
- Supervisor must fail startup if the abstract name is already occupied; it
  never attempts to displace an existing listener.

## Framing, limits, and request envelope

Each connection carries one newline-terminated JSON request and one
newline-terminated JSON response. The client does not half-close or wait for
EOF. Request and response frames are limited to 64 KiB. The connection deadline
is three seconds. At most 32 control connections are processed concurrently;
excess connections are closed immediately.

Unknown JSON fields, duplicate keys, trailing JSON values, invalid UTF-8,
missing delimiters, empty frames, oversized frames, and unsupported operations
are rejected. Every request contains a random request ID and idempotency key.
Core verifies that the response request ID exactly matches the request ID.

Example request:

```json
{
  "protocol_version": 1,
  "request_id": "core-<random>",
  "idempotency_key": "read-<random>",
  "operation": "list"
}
```

## Current read-only API

Only these operations are currently accepted:

- `list`: return the current in-memory runtime snapshot.
- `status`: return allowlisted metadata for one immutable instance ID.

Lifecycle mutations such as `provision`, `start`, `stop`, `remove`,
`rotate_identity`, and arbitrary execution are rejected. The server does not
pretend these operations exist.

Responses contain protocol version, request ID, status, stable code, and
bounded data. The current instance metadata allowlist is:

- immutable `instance_id`;
- plugin slug;
- lifecycle status;
- heartbeat timestamp.

No endpoint, private key, certificate path, database credential, DSN, bearer
token, environment variable, or arbitrary host file content is returned.

## Runtime registry

The active runtime registry exists only in Supervisor memory. There is no
`instances.json` file and no file-backed active-state source of truth.

- A complete observed snapshot is validated before publication and swapped
  atomically.
- Invalid snapshots and duplicate instance IDs are rejected without replacing
  the last valid snapshot.
- Each successful rebuild increments an in-memory generation.
- A Supervisor restart begins with an empty registry. Desired state or an old
  installation record is not evidence that a process is running.
- Runtime discovery/reconciliation is not implemented yet; therefore the
  current process starts empty and reports no instances until a trusted
  reconciler is implemented.

The first release supports one running instance per plugin slug. If multiple
instances exist without an explicit pool policy that binds delegation audiences
and identities, Core must fail closed rather than select arbitrarily.

## Planned lifecycle API and provisioning transaction

The following is a design contract only; these operations must not be enabled
until implemented and integration-tested.

The Supervisor will own the authoritative lifecycle state machine:

`staged -> pending -> provisioning -> starting -> healthy -> running`

Failure transitions go to `failed`; retirement goes through
`stopping -> stopped -> revoking -> removed`. Only `running` plus fresh
health checks and successful bidirectional mTLS verification may become
routable.

Provisioning must:

1. Resolve the package ID/version beneath a fixed package root using directory
   file descriptors and no-follow semantics; reject symlinks and path escapes.
2. Verify the manifest and trusted package signature before executing package
   code. Until signature verification exists, provisioning remains disabled.
3. Allocate a new immutable random instance ID and reserve it transactionally.
4. Create instance-owned writable data separately from the immutable release.
5. Create a dedicated plugin database and scoped credentials through a secret
   delivery mechanism. Credentials never appear in Core responses, logs,
   command arguments, or the registry.
6. Create an isolated systemd unit using `DynamicUser=yes`,
   `NoNewPrivileges=yes`, `PrivateTmp=yes`, `ProtectSystem=strict`,
   `ProtectHome=yes`, restrictive writable paths, address families, syscall
   filters, resource limits, and explicit network policy.
7. Generate each instance's private key inside its protected credential
   boundary. The issuer derives the permitted URI SAN from the Supervisor's
   authoritative instance record; callers cannot choose SANs or key paths.
8. Start the unit, verify process identity and health, then verify mTLS in both
   directions and delegation audience binding.
9. Publish the instance atomically only after all checks pass. On failure,
   stop the workload, revoke issued credentials, remove partial routing state,
   and preserve non-secret audit metadata.

The Supervisor must manage only fixed-prefix units generated from fixed
templates. It must never accept arbitrary unit names, unit contents, shell
fragments, executable paths, or package-controlled systemd directives.

## Identity and secret delivery

Every plugin instance has a unique mTLS identity bound to its immutable
instance ID and URI SAN. The plugin's private key is generated and retained
inside that instance's protected runtime credential boundary. It is never
returned to Core, another plugin, or the frontend.

Core has its own independent service identity and protected client key. For
Core-to-plugin calls, Core presents its Core client certificate and validates
the plugin server certificate against the configured private trust chain and
the exact registered service identity. For plugin-to-Core calls, Core validates
the plugin's client certificate and maps its URI SAN to an active instance.
The user's short-lived delegation token remains a separate authorization
layer and must be bound to the exact authorized instance/audience.

The current IPC response deliberately does not carry endpoints, CA paths, or
credentials. A future routing/configuration exchange must expose only
Supervisor-validated non-secret routing metadata and a constrained trust
reference. It must not expose plugin private keys or arbitrary host paths.
Core's private key must be provisioned independently through the Core service's
protected credential mechanism, never from plugin metadata or the Core
database. No fallback to `.env`, frontend data, or a file-backed registry is
allowed.

## Audit and activation gate

Audit accepted and rejected control requests with request ID, operation,
result code, peer UID/GID, and timestamp. Never log secrets, private keys,
bearer tokens, or authorization headers.

EduPlugin and MoneyPlugin remain inactive until all of the following exist and
have integration tests:

- authenticated control IPC and peer credential checks in both directions;
- signed package verification and immutable package resolution;
- systemd `DynamicUser` sandbox and resource/network restrictions;
- per-instance database and secret delivery;
- unique per-instance mTLS issuance, renewal, rotation, and revocation;
- verified mTLS in both Core-to-plugin and plugin-to-Core directions;
- delegation token audience bound to the exact authorized instance or explicit
  pool;
- health checks, runtime reconciliation, and atomic in-memory registry rebuild;
- rollback tests for every partial provisioning failure.

A staged ZIP is not an installed runtime, and a running process is not a
trusted plugin until every activation gate succeeds.


## Systemd unit template acceptance contract

The unit template is a host-owned security policy, not package metadata. The
Supervisor may select a fixed template and substitute only a validated,
immutable instance identifier and values resolved from trusted Supervisor
state. It must reject package-supplied unit fragments, drop-ins, environment
files, executable paths, working directories, writable paths, capabilities,
and systemd properties. The template and any launcher it references must be
installed by the host deployment as root-owned files that plugin workloads
cannot modify.

Every production plugin unit must satisfy these baseline properties:

- `DynamicUser=yes`; do not create or persist a Unix account per plugin and do
  not assume its numeric UID remains stable across starts.
- `NoNewPrivileges=yes`, `PrivateTmp=yes`, `PrivateDevices=yes`,
  `ProtectSystem=strict`, and `ProtectHome=yes`.
- No ambient or bounding capabilities unless a separately reviewed host
  runtime profile proves a specific capability is unavoidable.
- A fixed, host-owned `ExecStart` launcher. It must not use a shell, `eval`,
  or package-controlled command text. The plugin package must not choose the
  executable, arbitrary arguments, or environment variables.
- The immutable release is read-only. Writable state is limited to the
  instance's dedicated `StateDirectory` and, where needed, its dedicated
  `RuntimeDirectory`; no shared writable plugin directory is allowed.
- Explicit CPU, memory, task-count, and file-descriptor limits are mandatory.
  Network access is deny-by-default and must be granted only by a reviewed
  per-runtime profile; inability to enforce that profile is a provisioning
  failure, not a reason to silently widen access.

`DynamicUser` is an ephemeral runtime identity, not a credential store. The
Supervisor must not write a leaf private key into the release tree, package
directory, Core database, unit file, command line, or environment. Credential
delivery must use a protected per-unit systemd credential mechanism or an
equivalently reviewed host facility, with restrictive source ownership and
permissions. The service may necessarily read its own key at runtime; the
security goal is to prevent other instances, Core, logs, and ordinary package
files from obtaining it. Persistent instance data must use systemd-managed
state directories or another explicitly provisioned ownership model rather
than relying on a transient numeric UID.

A trusted runtime profile must define the plugin's launch ABI (including the
fixed host launcher, protocol/port contract, and any required runtime
dependencies) before an `ExecStart` can be generated. The current repository
does not yet define that ABI or provide a production launcher. Therefore this
contract intentionally does not invent an `ExecStart`, and the systemd
adapter must not create or start units yet. A unit that merely starts is not
evidence of authenticated plugin identity or readiness; the existing mTLS and
health-check activation gates still apply.


## Implementation increment: fixed-unit systemd adapter

The Supervisor now contains a bounded adapter foundation for blocking
`systemctl start` and `systemctl stop` operations against only the
instance-derived `yvsou-plugin@<instance-id>.service` unit. It validates the
immutable instance ID, compiles the executable and arguments into the binary,
uses a bounded context, and limits command output. A strict `MainPID` query
can supply an internal process-control handle only; it is never evidence of
plugin identity or health.

This adapter is not yet connected to the lifecycle manager or control socket.
It does not provision units, verify signed packages, deliver instance
credentials, or publish runtime observations. Therefore lifecycle mutation
requests continue to be rejected and activation remains disabled. The next
integration step must supply a trusted provisioner and a reviewed systemd
template contract before any mutation operation can be exposed.


The protocol now recognizes a narrow, typed lifecycle vocabulary: `prepare` (with a validated plugin slug), `start`, `stop`, `remove`, and `rotate_identity` (with a validated immutable instance ID). These operations are deliberately parsed as protocol requests but return `lifecycle_disabled`; they do not invoke a backend. Arbitrary execution and unknown operations remain invalid. This makes the disabled state explicit to clients without exposing a partially implemented mutation surface.

The lifecycle manager also performs compensating cleanup: incomplete prepared identity material is revoked, and a failed start or authenticated health check must stop any process before identity revocation. A backend may return a process handle alongside a start error; the manager retains that handle and identity if stopping the partial process fails. Cleanup failures remain in `Failed` state and can be retried through the manager's stop/cleanup path. These operations are internal foundations only; no IPC mutation is enabled, and no instance is published as routable.
