SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

# Plugin instance authentication

Core and each plugin communicate over HTTPS. mTLS is not required. Core
authorizes a plugin by its durable registered identity, public key, current
approval status, and explicitly granted scopes. Core does not manage plugin
processes.

## Credentials

- **Plugin signing key:** a persistent Ed25519 private key held by the
  independent plugin runtime. It proves identity during registration and
  signs plugin-to-Core requests. It never leaves the plugin.
- **Optional encryption key:** a separate X25519 key pair. It may be used
  for sealed delivery, but encryption does not replace Core signature
  verification against a pre-trusted Core signing key.
- **Runtime bearer:** a short-lived bearer credential bound to the registered
  plugin identity and key generation. Core rejects it when the identity is
  disabled, revoked, expired, or missing the required scope.
- **User delegation bearer:** a separate short-lived, one-time credential
  issued by Core for a specific plugin, user, and narrow scope. It is not an
  identity credential and cannot authorize administrative operations.

## Restart behavior

Plugins manage their own process restarts and recovery. An ordinary plugin
process restart does not by itself change the registered identity or its
permissions, provided the same registered signing key remains protected and
in use. A key rotation is an explicit registration operation.

A Core application restart does not require process discovery or runtime
Supervisor reconstruction. Durable identity and approval records remain the
source of authorization state. Short-lived credentials are still subject to
expiry, signature, nonce, and current authorization checks.

Disable and revoke affect authorization only. They do not stop or signal the
plugin process. Core API guards reject protected requests from disabled or
revoked identities.

## Legacy introspection

Static PLUGIN_CREDENTIALS_JSON credentials must not be treated as proof of a
plugin's registered identity. The legacy introspection endpoint remains
fail-closed until the identity-based authentication and authorization path
is fully implemented and tested.

Neither plugin identity nor user-delegation credentials are administrator
credentials. Never expose credentials in URLs, frontend code, logs, or
error responses.
