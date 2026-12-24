SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-FileContributor: Lican Huang
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

# Host Plugin Supervisor control protocol

## Status

The Supervisor is a separate Linux Go service. It never runs inside Laravel,
PHP-FPM, a queue worker, or a plugin workload. It does not execute shell
commands or accept caller-supplied executable paths or arguments.

The current implementation supports only authenticated `list` and `status`
requests. Lifecycle mutation, instance-secret provisioning, secure secret
delivery, and authenticated secret retrieval are not yet exposed over IPC.
Plugin activation remains disabled.

## Control socket and peer authentication

- Linux abstract Unix socket: `@yvsou-plugin-supervisor-control`.
- The leading `@` is Go's abstract-namespace notation; PHP connects using a
  leading NUL byte in the Linux socket address.
- The socket name is public and is not authentication.
- Supervisor checks `SO_PEERCRED` on every accepted connection and permits
  only the exact configured Core UID and GID.
- Core checks `SO_PEERCRED` immediately after connecting and requires the
  server UID to be root before sending any request.
- Plugin workloads and unrelated services must not run under the Core UID/GID.

## Framing and request envelope

Each connection carries one newline-terminated JSON request and one
newline-terminated JSON response. Request and response frames are limited to
64 KiB. The connection deadline is three seconds. At most 32 control
connections are processed concurrently.

Unknown JSON fields, duplicate keys, trailing JSON values, invalid UTF-8,
missing delimiters, empty frames, oversized frames, and unsupported operations
are rejected. Every request contains a random request ID and idempotency key.
Core verifies that the response request ID exactly matches the request ID.

## Current read-only API

Only these operations are accepted:

- `list`: return the current in-memory runtime snapshot.
- `status`: return allowlisted metadata for one immutable instance ID.

Lifecycle mutations and arbitrary execution are rejected. Instance metadata
contains only immutable `instance_id`, plugin slug, lifecycle status, and
heartbeat timestamp. No endpoint, bearer secret, credential hash, private key,
DSN, environment variable, or arbitrary host file content is returned.

## Planned bearer credential protocol

The Supervisor will generate a cryptographically random secret for each
immutable plugin instance and retain the plaintext only in protected
Supervisor-owned state. The runtime receives the secret through a protected
launch environment/credential channel. Core stores only the SHA-256 hash for
inbound introspection and obtains the plaintext from Supervisor over the
root-authenticated local socket when making Core-to-plugin requests.

A future secret-retrieval IPC response must be available only to the exact
configured Core UID/GID, only for a healthy active instance, and never through
ordinary `list` or `status`. Secret values must be excluded from logs,
diagnostics, and status snapshots. Rotation must update runtime and Core
authentication atomically or keep the instance unroutable until both sides
agree. Revocation must make the instance immediately unavailable.

The user delegation token is independent of the instance secret. It is
short-lived, single-use, and bound to plugin, exact instance ID, user, audience,
and scopes. Core authenticates the instance before atomically consuming the
delegation token.

HTTPS server certificate and hostname verification remain mandatory in both
directions. Client certificates are not part of this protocol.

## Activation gate

The current registry is in-memory and starts empty. Lifecycle mutation and
runtime reconciliation are not yet wired into the control server. Do not
activate EduPlugin or MoneyPlugin until secure secret persistence and delivery,
Core secret retrieval, both communication directions, health checks,
rotation/revocation, and end-to-end authorization tests are complete.
