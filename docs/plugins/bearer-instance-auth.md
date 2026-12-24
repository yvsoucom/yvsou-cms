SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-FileContributor: Lican Huang
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

# Bearer authentication for plugin instances

The plugin platform uses REST with HTTPS for remote traffic and loopback
HTTP/HTTPS for same-host deployments.

## Separate bearer credentials

- **Admin bearer:** authorizes an administrator to register, configure,
  enable, disable, rotate, and revoke plugin instances through Core.
- **Instance bearer:** a 256-bit random secret generated for one immutable
  plugin instance. Core stores an encrypted copy using Laravel encryption and
  a SHA-256 hash for inbound verification. It is never returned in registry
  listings or health status. It is sent in
  `X-Plugin-Instance-ID` and `X-Plugin-Instance-Secret`.
- **User delegation bearer:** a short-lived, one-time Core token bound to the
  plugin, exact instance ID, user, and allowed scopes. It is sent as
  `Authorization: Bearer` for user-scoped requests.

The plugin must authenticate the instance credential independently from the
user delegation. Never use the instance secret as the user's identity or as
an administrator credential.

## Lifecycle

- Generate secrets using a cryptographically secure random source.
- Encrypt recoverable outbound credentials at rest; store only SHA-256 hashes
  in the inbound authentication table.
- Scope each credential to one plugin and immutable instance ID.
- Rotation replaces the encrypted secret and hash in one database
  transaction; the previous secret stops authenticating.
- Revocation disables routing and inbound authentication and clears the
  encrypted secret.
- Never put credentials in URLs, query strings, browser code, process
  arguments, logs, or status responses.
- User delegation is atomically claimed and can be introspected only once.

## Current boundary

Core credential storage, hash verification, rotation, revocation, REST
gateway headers, and health-check authentication are implemented in PHP.
The credential service returns a newly generated secret once to its trusted
registration caller. An administrator-facing registration and secure
one-time delivery flow, runtime-side credential installation, and complete
bidirectional integration tests are still required. Plugin activation remains
disabled by default.
