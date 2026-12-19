<!--
SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
-->

# Isolated plugin supervisor control protocol

## Status

This is a protocol specification only. It is not an implemented supervisor, credential broker, runtime gateway, or proof of isolation. Core activation must remain blocked until an implementation passes the acceptance tests in `ISOLATED_RUNTIME_LIFECYCLE.md`.

## Trust boundary

The supervisor is a separately installed Linux host service. It is not a Laravel package and is not loaded by Composer. Core communicates with it through a local Unix-domain socket. The socket must not listen on a public TCP interface.

The Core web-process identity receives access only to the fixed control API. It does not receive root privileges, a Docker/Podman socket, a systemd manager socket, or arbitrary command execution. The supervisor exposes no shell, command, unit-file, mount, host-path, image, or environment passthrough operation.

The supervisor validates the connecting process using Unix peer credentials and an administrator-provisioned allowlist. Socket permissions alone are not the complete authorization check. The supervisor accepts requests only from the configured Core service identity and only for registered plugin IDs.

The supervisor itself uses a dedicated host identity and a fixed, administrator-installed runtime policy. If privileged host operations are required, they are implemented as narrow fixed operations inside the supervisor; Core cannot choose an executable, arguments, unit name, UID, mount path, or host path.

## Transport and message envelope

Use a length-delimited UTF-8 JSON message over the Unix socket. Enforce a small maximum frame size (64 KiB), strict JSON decoding, bounded read/write deadlines, and one request per frame. Reject duplicate JSON keys, unknown operation names, unknown fields, invalid encodings, oversized values, and trailing frame data.

Every request contains:
- `protocol`: exact supported protocol version;
- `request_id`: Core-generated UUID for audit correlation;
- `idempotency_key`: unique key for state-changing retries;
- `operation`: one of the fixed operations below;
- `plugin_id`: validated Core plugin identifier;
- `generation`: monotonically increasing deployment generation;
- `package_digest`: immutable SHA-256 digest of the staged package.

Every response contains:
- `protocol`;
- `request_id`;
- `status`: `ok` or a stable machine-readable error code;
- `plugin_id`;
- `generation`;
- `supervisor_instance_id`;
- `observed_at`.

Do not include passwords, private keys, bearer tokens, environment contents, raw command output, or arbitrary filesystem paths in responses or logs. Diagnostics are bounded and redacted.

## Fixed operations

The first protocol version supports only:

1. `inspect`: return the supervisor's recorded state for the exact plugin ID and generation. It must not start or modify a workload.
2. `provision`: stage the exact validated package digest and create a disabled runtime from administrator-installed policy. It is idempotent for the same idempotency key and generation.
3. `deliver_database_credential`: accept a bounded secret payload over the authenticated local socket, bind it to plugin ID, generation, and credential version, and store it using the host's protected credential mechanism. Never write it into argv, environment variables, plugin files, ordinary logs, or a world-readable temporary file.
4. `verify`: issue or validate a single-use, short-lived runtime challenge and return the identity observed by the supervisor. Verification binds plugin ID, generation, package digest, runtime instance, protocol, and database credential version.
5. `stop`: remove the runtime from service discovery first, then stop the exact registered workload. A stop request for an older generation must not stop a newer generation.
6. `remove_code`: remove only the staged code for the exact plugin generation after the supervisor confirms that generation is stopped and unroutable. It never deletes database data.
7. `health`: return bounded runtime health metadata for the exact registered generation. Health alone never creates or renews activation authorization.

There is deliberately no `exec`, `run_command`, `set_url`, `mount_path`, `set_image`, `set_user`, `delete_database`, or arbitrary `proxy` operation.

## Runtime identity

The supervisor generates a cryptographically random runtime instance ID. It records the plugin ID, generation, package digest, runtime policy version, protocol version, and database credential version in its own protected state.

A runtime is not trusted because it returns its own plugin name or an HTTP 200 response. The supervisor obtains identity through a protected local channel and validates a Core-generated single-use challenge. Challenges expire quickly, are invalidated after use, and are bound to the current generation and credential version.

Core records the supervisor instance ID and verification result. Restart, package replacement, credential rotation, policy change, or supervisor identity change invalidates the prior result.

## Filesystem and process policy

The supervisor derives all host paths from a fixed administrator-owned root and the validated plugin ID. It rejects symlinks in every path component and verifies canonical paths remain beneath the configured root.

The runtime receives:
- read-only access to its immutable plugin package;
- write access only to its own private state/data directory;
- its own database credential through the protected credential channel;
- only explicitly allowed network access;
- strict CPU, memory, process, file-descriptor, disk, and execution-time limits.

It receives no Core source, Core storage, Core environment, Core application key, Core database credentials, supervisor socket, container socket, host PID namespace, or other plugin directories. It runs as a non-root identity with privilege escalation disabled and a restrictive syscall/security profile.

Plugin-supplied shell scripts, systemd unit files, container specifications, images, entrypoints, environment variable names, host paths, and runtime options are never executed or trusted. Runtime launch policy is administrator-installed and Core-owned.

## Credential delivery

Core decrypts the selected plugin database configuration only for the delivery operation and sends it over the authenticated local socket. The supervisor validates the plugin ID, generation, and monotonically increasing credential version before accepting it. It must reject stale versions and replayed idempotency keys.

The supervisor stores credentials using a protected host credential mechanism and exposes them only to the matching runtime. The runtime acknowledges the exact credential version over its protected channel. Core clears `verified_at` and removes routing eligibility on every credential change. Credential rotation must verify the new credential before retiring the old credential.

Do not include database passwords in request IDs, exception messages, supervisor logs, health responses, process command lines, or environment variables.

## Ordering and concurrency

- Provision and stop operations are idempotent by plugin ID, generation, package digest, and idempotency key.
- State-changing operations for one plugin are serialized by a supervisor-owned per-plugin lock.
- A stale generation can never overwrite or stop a newer generation.
- The supervisor persists desired and observed state before acknowledging a successful state transition.
- On supervisor restart, all workloads are treated as unverified until reconciliation and fresh challenge verification complete.
- Core must time out and fail closed if the supervisor is unavailable, returns an unknown protocol, or reports ambiguous state.

## Audit and acceptance

Record operation, actor identity, plugin ID, generation, digest, request ID, idempotency key, outcome, supervisor instance ID, and timestamp. Never record secret payloads.

Before enabling this protocol in production, tests must demonstrate:
- public network access to the control socket is impossible;
- an unapproved OS identity cannot call the control API;
- an approved Core identity cannot execute arbitrary host commands or choose arbitrary paths;
- unknown fields, oversized frames, replayed idempotency keys, stale generations, and expired challenges are rejected;
- one plugin cannot inspect, stop, or access another plugin's workload or credential;
- credential versions are monotonic and secret values never appear in logs, argv, or environment;
- a supervisor restart invalidates all previous runtime verification;
- runtime package mounts are read-only and Core paths/secrets are inaccessible;
- disable removes routing before stopping the process;
- code removal cannot delete plugin database data.
