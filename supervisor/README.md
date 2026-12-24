SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-FileContributor: Lican Huang
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

# Host Plugin Supervisor

This is a separate Linux Go service. It is not loaded by Laravel and does not
run plugin code in the Core process.

## Runtime registry

The active runtime registry exists only in Supervisor memory. It stores
validated observed metadata: immutable instance ID, plugin slug, lifecycle
status, and heartbeat timestamp. Snapshots are validated before atomic
publication. Duplicate IDs and invalid metadata are rejected. A Supervisor
restart begins with an empty registry.

The read-only control API uses a Linux abstract Unix socket and authenticates
the exact Core UID/GID with `SO_PEERCRED`. Core verifies that the socket peer
is root before sending requests. The current API exposes only `list` and
`status`; lifecycle mutation and credential retrieval are not enabled.

## Bearer-only plugin identity

Plugin instances use HTTPS with ordinary server certificate and hostname
verification. Client certificates and the previous mTLS PKI lifecycle are
retired.

Each immutable instance receives a cryptographically random bearer secret.
The secret must be generated and retained by the trusted Supervisor, delivered
to the runtime through a protected launch credential channel, and made
available to Core only over authenticated local IPC. Core stores only the
SHA-256 hash for plugin-to-Core introspection; it must not persist plaintext
or expose secrets through list/status responses.

The user delegation token remains separate from the instance credential. It is
short-lived, one-time-use, and bound to the exact plugin instance, user,
audience, and scopes. Core authenticates the instance before consuming the
delegation token.

## Current implementation boundary

Implemented: strict read-only IPC, in-memory runtime registry, hash-only Core
instance credential lifecycle, exact-instance delegation binding, plugin
runtime bearer introspection, and a Supervisor HTTPS bearer health-check
primitive.

Not yet implemented: production runtime backend, Supervisor-owned secret
persistence and delivery, Core secret retrieval over IPC, lifecycle mutation,
and end-to-end Core-to-plugin bearer authentication. Activation remains
disabled. Do not enable EduPlugin or MoneyPlugin until the full credential
handoff and health lifecycle pass integration tests.
