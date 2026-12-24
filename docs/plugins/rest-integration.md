SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

# Independent plugin REST integration

## Architecture

Every plugin is an independent application with its own runtime, deployment,
configuration, data store, and REST API. It may run on the same server as Core
or on a remote server. Both cases use the same REST contract; same-server
instances use loopback HTTP or HTTPS, and remote instances require HTTPS.

Core is only the plugin instance registry, credential manager, REST gateway,
and health-status manager. Core never loads plugin PHP, calls plugin classes
in-process, or starts, stops, restarts, or supervises plugin processes.

## Identity and user context

Three bearer credentials are intentionally separate:

- Admin bearer: authorizes management operations in Core.
- Instance bearer: a random per-instance secret. Core stores an encrypted
  copy for outbound REST calls and a SHA-256 hash for inbound plugin
  authentication. It is sent in `X-Plugin-Instance-Secret`, together with
  `X-Plugin-Instance-ID`.
- User delegation bearer: a short-lived, one-time Core token bound to the
  plugin, exact instance ID, user, and scopes. Core sends it as
  `Authorization: Bearer` when calling a plugin on behalf of a user.

A plugin calling Core's
`POST /api/v1/plugins/{plugin}/introspect` sends the instance identity headers
and the one-time user delegation bearer token. Core authenticates the exact
instance before consuming the delegation token. Never replace user identity
with the instance credential.

## Core-to-plugin API

Core calls only fixed operations on the registered endpoint:

- `POST /api/v1/core/shortcodes/render`
- `POST /api/v1/core/filters/apply`
- `GET /api/v1/health`

The endpoint comes from the Core database registry, never from user input,
shortcode attributes, or plugin package metadata. Redirects are disabled;
responses must be JSON and within configured size limits. Remote HTTPS
connections use standard server certificate-chain and hostname verification.

## Registry and routing

The `plugin_instances` table stores plugin slug, immutable instance ID,
REST endpoint, version, enabled flag, administrative status, health status,
last health check, last healthy timestamp, latency, and a sanitized error.
New registrations are disabled by default.

A request is routable only when exactly one instance matches the plugin and
exact instance ID, is explicitly enabled, remains registered, and has a
recent healthy result. Multiple instances fail closed until a routing/pool
policy is deliberately implemented.

## Health and lifecycle

Core calls the plugin's authenticated REST health endpoint every minute and
records the result. Health checks do not launch or recover processes. The
plugin's deployment environment owns its runtime lifecycle and recovery.

See [the health API contract](health-api-contract.md) and
[bearer instance authentication](bearer-instance-auth.md).

## Activation gate

Production activation remains disabled until the plugin registration and
one-time secret delivery flow is exposed to administrators, credential
rotation/revocation and both REST directions pass end-to-end tests, and the
plugin runtimes implement the exact health contract. Remote connections use
HTTPS; same-host connections may use loopback HTTP.
