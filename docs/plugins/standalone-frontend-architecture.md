SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-FileContributor: Lican Huang
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

# Standalone plugin applications and Core-integrated navigation

## Decision

EduPlugin and MoneyPlugin are independent applications with their own
runtime, frontend, routes, static assets, and database. Each must work at its
own deployment origin. Core may provide a navigation entry or a trusted
reverse-proxy route, but it never loads plugin PHP, models, routes, migrations,
or frontend code into the Core process.

Same-server and remote plugin instances use the same REST API contract.

## Browser and authentication boundary

- The browser authenticates with Core. Core checks the user's permission to
  launch the selected plugin.
- Core creates a short-lived, single-use launch grant bound to the exact
  plugin instance, user, audience, expiry, and minimal scopes.
- The plugin exchanges the grant server-to-server with Core using its
  per-instance bearer credential. Core authenticates the instance before
  consuming the grant.
- The plugin establishes its own secure browser session after the exchange.
  Browser cookies must be Secure, HttpOnly, SameSite=Lax or stricter, scoped
  to the plugin path/host, and protected against CSRF.
- Do not expose instance credentials or unrestricted Core access tokens to
  plugin JavaScript, URLs, browser storage, or referrer-visible redirects.
- Plugin-to-Core requests carry the same per-instance bearer identity plus a
  short-lived, audience-limited user delegation context. Core validates both
  independently.
- HTTPS is required for remote traffic. Client certificates and mTLS are not
  required. Loopback HTTP may be used only for same-host deployments.

## Routing and frontend delivery

Core navigation links to a stable route such as /apps/{plugin-slug}.
Any reverse-proxy target comes only from the Core registry, never from a
browser request or plugin manifest at request time. The proxy must strip
untrusted identity headers and enforce request/response size and timeout
limits.

The standalone origin and Core-proxied origin use the same frontend build and
API contract. Plugin assets are served by the plugin runtime or its static
asset host, not by Core's PHP application.

## Independent operation

A plugin must be able to start, serve its own UI, and access its own database
without Core being available. Core-dependent sign-in, membership, billing,
and authorization operations fail closed while Core is unavailable. Plugin
work that is entirely local may continue. Retryable Core operations require
bounded retries, idempotency keys, and explicit pending states.

## Current implementation status

The Core repository contains the REST-only plugin registry, encrypted
instance credential manager, REST gateway, and health-status checker. New
instances are disabled until their credentials are delivered to the runtime,
their health endpoint passes, and an administrator explicitly enables them.

The independent frontend launch/session exchange, Core navigation/proxy, and
plugin-side health endpoint implementation remain separate follow-up work.
Do not activate either plugin before the complete authentication and
authorization integration passes end-to-end tests.
