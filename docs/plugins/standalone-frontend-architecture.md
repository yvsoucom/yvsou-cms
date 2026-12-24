SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-FileContributor: Lican Huang
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

# Standalone plugin applications

## Decision

Every plugin is an independent application. It owns its frontend (if any),
REST API, routes, assets, runtime, configuration, database, deployment,
health endpoint, logs, and recovery. A plugin may be frontend-backed or
backend-only.

Core does not load plugin PHP, install or execute packages, maintain a
database instance registry, create instance IDs, or manage plugin processes.
Core uses static deployment configuration for plugin REST endpoint routing;
this is not an instance registry.

## Frontend and Core authentication

Core navigation can link to the plugin's deployment URL. The browser
communicates directly with the plugin's REST API. The plugin owns its
frontend session, CORS, CSRF protection, and API authorization.

When a plugin needs Core user or domain information, its backend calls Core's
generic REST APIs. For user-scoped operations initiated through Core's
server-side shortcode/filter bridge, Core issues a short-lived, one-time
delegation token bound to the plugin, user, and scope. The plugin backend
authenticates to Core's introspection endpoint using its own backend-only
bearer secret and submits the delegation token. The plugin enforces the
returned scopes. Never expose either secret or a Core administrator token to
browser JavaScript.

A backend-only plugin uses the same backend-to-Core REST contract and does
not need a browser pairing or frontend.

## Independent operation and failure handling

A plugin must be able to start and perform plugin-local work without Core.
Core-dependent sign-in, membership, billing, and authorization operations
fail closed while Core is unavailable. Retryable operations use bounded
retries, idempotency keys, and explicit pending states.

Core's remote shortcode and filter integration uses bounded timeouts and
graceful fallbacks. A plugin outage must not prevent Core startup, default
rendering, or unrelated Core functionality.

## Transport

Remote connections use HTTPS with normal server-certificate and hostname
verification. No mTLS, client certificates, per-instance credentials, or
Core-managed process lifecycle is part of this architecture. A plugin's
backend bearer secret is configured outside Core's database and rotated
through deployment configuration.
