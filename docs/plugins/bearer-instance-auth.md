SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-FileContributor: Lican Huang
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

# Bearer authentication for plugin instances

The target transport is HTTPS with two independent credentials:

- **Instance credential:** a 256-bit random secret generated for one immutable
  plugin instance. Core stores only its SHA-256 hash, bound to the plugin slug
  and instance ID. The plaintext is returned only to the trusted provisioning
  path and must be delivered directly to the runtime without logs, shared
  files, browser exposure, or process arguments.
- **User delegation:** a short-lived, one-time Core token bound to the same
  plugin and exact instance ID, the user, and the allowed scopes.

The plugin sends the instance ID and secret in
`X-Plugin-Instance-ID` and `X-Plugin-Instance-Secret`, and the user
delegation in `Authorization: Bearer`. Core verifies the instance credential
before claiming the delegation token. Forwarded-certificate and caller-supplied
plugin identity headers are not authentication.

HTTPS server certificate and hostname verification remain mandatory in both
directions. A private CA bundle may be configured for Core's server identity;
client certificates are not used by this protocol. Redirects must be disabled
for authenticated requests.

## Lifecycle requirements

- Generate secrets with a cryptographically secure random source.
- Persist only SHA-256 hashes; never log or return the stored hash.
- Scope each secret to one plugin and immutable instance ID.
- Rotation atomically replaces the hash; the old secret stops working.
- Revocation disables authentication immediately.
- Provisioning and delivery must occur over the root-authenticated local
  Supervisor control channel. The secret must not be returned by ordinary
  runtime list/status APIs.
- User delegation is claimed atomically and can be introspected only once.
- Plugin activation remains disabled until Supervisor provisioning and secure
  delivery, Core-to-plugin bearer authentication, plugin-to-Core introspection,
  replay/rotation/revocation tests, and end-to-end tests all pass.

## Current implementation boundary

Core now has hash-only instance credential storage, verification, rotation,
revocation, and exact-instance delegation binding. Plugin runtimes send their
instance bearer identity when introspecting user delegation and retain HTTPS
server verification. Supervisor provisioning/delivery and the Core-to-plugin
gateway handoff are not yet complete; therefore the gateway and plugin
activation remain fail-closed. Do not enable production instances yet.
