SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-FileContributor: Lican Huang
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

# Isolated plugin REST integration

## Trust boundary

Core remains the only browser-facing authentication authority. It mints a random,
short-lived delegation credential for the authenticated user and one plugin
instance. The database stores only its SHA-256 hash, plugin audience, narrow
operation scope, and expiry. Core revokes and deletes the credential after the
plugin request completes. It cannot authenticate against ordinary Core API
routes.

A plugin verifies the credential by calling:

`POST /api/v1/plugins/{plugin}/introspect`

with the delegation credential as its bearer token. Core returns only the
initiating Core user ID, exact audience, allowed scopes, and expiry. The plugin
must reject a mismatched audience or missing operation scope. It must not accept
a browser's personal Core token or a user ID from the request payload as proof
of identity.

## Plugin instance discovery

Core does not use `config/plugins.php`, `.env` plugin settings, plugin
directories, or plugin-provided metadata to discover or enable services.

The Core `PluginSupervisorManager` obtains a validated runtime snapshot
from the host Plugin Supervisor over the Linux abstract Unix socket, with
`SO_PEERCRED` authentication in both directions. The active registry exists
only in Supervisor memory; there is no `instances.json` file or file-backed
runtime source of truth. Core keeps only a request-scoped validated snapshot.
The current read-only protocol exposes immutable instance ID, plugin slug,
status, and heartbeat timestamp. It deliberately does not expose endpoints,
certificate paths, private keys, credentials, or DSNs. Runtime reconciliation
and secure mTLS configuration delivery are not implemented, so the gateway
cannot route plugin requests and activation remains blocked. See
[the supervisor runtime registry contract](supervisor-runtime-registry.md)
and [the Supervisor control protocol](supervisor-control-protocol.md).

Only a fresh `running` instance with authenticated mTLS health checks
will eventually be eligible. At present the Supervisor starts with an empty
registry and has no trusted runtime reconciler, so no plugin instance is
eligible. Multiple instances per slug are not routable until an explicit pool
selection policy binds the delegation audience and instance identity.

## mTLS lifecycle

The required instance identity, private-PKI, provisioning, renewal, rotation,
revocation, compromise recovery, auditing, and activation requirements are
defined in [mTLS identity and certificate lifecycle](mtls-lifecycle.md).
The Core gateway presents the instance-specific client certificate and
validates the plugin server against the instance's private CA bundle. Normal
hostname verification remains enabled and redirects are disabled.

This Core integration does not create a CA, issue certificates, provision
plugin keys, configure the inbound Core listener, or make plugin runtimes
mTLS-capable. The host-level Plugin SupervisorManager and deployment layer
must implement those functions. Keep EduPlugin and MoneyPlugin unavailable
until bidirectional mTLS, plugin-to-Core peer identity verification, delegation
audience binding, revocation and end-to-end authorization tests pass.

## Plugin instance authentication gap

The one-time delegation credential proves the initiating Core user and limits
the credential to one plugin audience and one successful introspection. It
does **not** authenticate which network caller is performing that first
introspection. A party that steals the credential before the legitimate plugin
uses it could win the first-use race. One-time consumption limits replay after
that point; it does not solve first-use theft.

Therefore, the current bearer-only introspection exchange is not a complete
plugin-instance authentication protocol. Do not enable production plugin
traffic until both directions authenticate the peer instance with the
registered mTLS identity. Any identity asserted through proxy headers must be
stripped at the public edge and re-injected only by a trusted ingress that the
application explicitly authenticates. A client-supplied plugin ID or
forwarded-certificate header is not proof of instance identity.

## Core-to-plugin operations

Core calls only endpoints resolved from the supervisor-generated runtime
registry:

- `POST /api/v1/core/shortcodes/render` with `shortcodes.render`
- `POST /api/v1/core/filters/apply` with `filters.apply`

Shortcode response contract: JSON object with a string `html` field. Core
sanitizes the returned markup with HTMLPurifier before rendering it. Slash
namespaced shortcodes such as `[eduplugin/course-list]` are dispatched from
the normal Core shortcode rendering path.

Filter response contract: JSON object with a `value` field. Core accepts only
JSON-compatible scalar, array, or null values; returned strings are sanitized.
Slash-namespaced filters such as `eduplugin/course-count` are routed to the
isolated plugin filter endpoint. Unqualified filters remain Core-owned.

The gateway requires HTTPS and per-instance mutual TLS, disables redirects,
uses short connect/total timeouts, rejects non-JSON or oversized responses,
and never reads endpoints from shortcode attributes or request data.

## Current functional slice

EduPlugin currently implements:
- `[eduplugin/course-list]`: lists only courses whose
  `core_owner_user_id` matches the authenticated Core subject.
- `eduplugin/course-count`: returns that same user's course count.

MoneyPlugin currently implements:
- `[moneyplugin/account-summary]`: lists only the authenticated Core user's
  own account codes, currencies, and statuses.
- `moneyplugin/account-count`: returns that same user's account count.

Both runtimes initialize only the minimum plugin-owned tables needed for
those read operations. HTML values are escaped in the plugin and sanitized
again by Core.

## Explicitly not enabled

The current vertical slices are read-only. Course creation/editing, Core
domain membership-dependent EduPlugin operations, exam authoring, question
banks, attempts, grading, MoneyPlugin account provisioning, ledger posting,
balance calculation, payment orders, callbacks, settlement, refunds, and
legacy financial-data import remain disabled.

The plugin-to-Core delegated API exchange and authenticated domain-membership
client must verify the registered peer instance before activation. Do not infer
domain membership from ownership or from a shortcode request. Do not enable
either plugin in production until that bidirectional identity contract and its
object-level authorization tests are complete.
