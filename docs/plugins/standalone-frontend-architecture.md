SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-FileContributor: Lican Huang
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

# Standalone plugin applications

## Decision

Every plugin is a fully independent application. It owns its frontend (if
any), REST API, routes, assets, runtime, configuration, database,
authentication integration, deployment, health checks, logs, and recovery.
A plugin may be frontend-backed or backend-only.

Core does not register, identify, install, activate, proxy, monitor, or manage
plugin instances. Core does not need to know plugin names, endpoints, instance
IDs, or plugin secrets.

## Frontend and authentication

Core navigation links to the plugin's deployment URL. The browser communicates
directly with the plugin's REST API. The plugin owns its frontend session,
CORS, CSRF protection, and API authorization.

When a plugin needs Core user or domain information, its backend calls Core's
generic REST authentication and permission APIs. Core validates the user's
credential and permissions without identifying the calling plugin. Never
expose Core administrator credentials or unrestricted long-lived user tokens
to plugin JavaScript.

A backend-only plugin uses the same backend-to-Core REST contract and does not
need a setup page, browser pairing, or frontend.

## Independent operation and failure handling

A plugin must be able to start and perform plugin-local work without Core.
Core-dependent sign-in, membership, billing, and authorization operations fail
closed while Core is unavailable. Retryable operations use bounded retries,
idempotency keys, and explicit pending states.

A plugin outage or faulty release is handled by that plugin's deployment
environment. It must not affect Core startup or unrelated Core functionality.

## Transport

Remote connections use HTTPS with normal server-certificate and hostname
verification. No mTLS, client certificates, plugin instance bearer, or
Core-managed secret delivery is part of this architecture.
