SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-FileContributor: Lican Huang
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

# Standalone plugin applications and Core-integrated navigation

## Decision

EduPlugin and MoneyPlugin are independent applications with their own runtime,
frontend, routes, static assets, and database. Core remains the platform shell:
it owns sign-in, the user and permission authority, plugin registry, navigation,
instance management, and the trusted plugin-to-Core API.

The same plugin frontend must be usable in two ways:

1. Directly at its independently deployed plugin origin for standalone
   operation and administration.
2. Through a Core navigation entry, preferably via a same-origin reverse
   proxy to the registered plugin instance. Core must not load plugin PHP,
   models, routes, migrations, or frontend code into the Core process.

## Browser and authentication boundary

- The browser authenticates with Core. Core checks the user's permission to
  launch the selected plugin and instance.
- Core creates a short-lived, single-use launch grant with an exact plugin
  instance audience and minimal scopes. It must not put a bearer token in a
  URL, query string, browser storage, or referrer-visible redirect.
- The plugin exchanges the grant server-to-server with Core over mutually
  authenticated TLS. The grant must be bound to the registered plugin
  instance's certificate identity, audience, expiry, and one-time nonce.
- Core must authenticate the plugin peer before consuming the grant. A
  bearer-only first-use introspection is insufficient because a stolen grant
  could win the first-use race.
- The plugin establishes its own secure browser session after the exchange.
  Browser cookies must be Secure, HttpOnly, SameSite=Lax or stricter, scoped
  to the plugin path/host, and protected against CSRF. Do not forward the
  user's unrestricted Core access token to plugin JavaScript.
- Plugin-to-Core requests use the plugin instance mTLS identity plus a
  short-lived, audience-limited user delegation context. Core independently
  validates the peer instance and user authorization on every protected
  operation.
- Core strips untrusted identity headers at ingress. Forwarded certificate or
  user identity headers are accepted only from an explicitly authenticated
  trusted proxy.

## Routing and frontend delivery

The Core registry stores the approved plugin slug, instance ID, public
frontend origin or trusted proxy target, runtime version, and lifecycle state.
Only Core-controlled registry data may determine a proxy target; never accept
a target URL from a browser request or plugin manifest at request time.

Core navigation links to a stable Core route such as
`/apps/{plugin-slug}`. The Core gateway resolves the registered instance,
checks authorization, and proxies the browser request to that instance. The
proxy must preserve safe HTTP semantics, strip hop-by-hop and untrusted
identity headers, enforce request/response size and timeout limits, and avoid
rewriting arbitrary locations or cookies. If a safe reverse proxy cannot be
provided, Core may link to the plugin's HTTPS origin and use the same
single-use launch-grant flow.

The standalone origin and Core-proxied origin must share the same frontend
build and API contract. Plugin assets are served by the plugin runtime or its
static asset host, not by Core's PHP application.

## Independent operation

A plugin must be able to start, serve its own UI, and access its own database
without Core being available. Core-dependent sign-in, membership, billing,
and authorization operations fail closed while Core is unavailable. Plugin
work that is entirely local may continue. Retryable Core operations require
bounded retries, idempotency keys, and explicit pending states; do not silently
pretend a Core-dependent operation succeeded.

## Current implementation status

The parent CMS repository now pins the independently maintained `dev-4`
revisions of EduPlugin and MoneyPlugin as submodules. Their existing isolated
runtime foundations, plugin-owned database boundaries, and fail-closed legacy
providers are therefore the versions consumed by a fresh recursive clone.

This is not yet a production-ready standalone frontend or activation path:

- The current runtime entrypoints expose only a development health endpoint;
  business routes remain disabled.
- EduPlugin's authoring services and MoneyPlugin's accounting foundations are
  not yet wired to complete standalone UI workflows.
- The browser launch/session exchange and authenticated bidirectional mTLS
  instance identity are not complete.
- Core's registry-backed reverse proxy and navigation integration are not
  complete.
- Legacy plugin routes, migrations, payment callbacks, and activation remain
  disabled.

Do not enable either plugin until the launch/session exchange, mTLS identity,
authorization, isolated database, frontend routing, and end-to-end tests pass.
