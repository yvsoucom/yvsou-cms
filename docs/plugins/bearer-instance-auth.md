SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

# Plugin instance authentication

Core and each plugin communicate over HTTPS. mTLS is not required. The Core
PHP Supervisor is the authority for locally managed runtime instances; remote
plugin deployments use their separately configured integration credentials.

## Credentials

- **Instance signing key:** a persistent Ed25519 private key held by the
  plugin runtime. It proves instance identity during registration and signs
  plugin-to-Core requests. It never leaves the plugin.
- **Optional encryption key:** a separate X25519 key pair. It may be used
  for sealed delivery, but encryption does not replace Core signature
  verification against a pre-trusted Core signing key.
- **Runtime bearer:** a short-lived bearer credential issued only after
  successful Supervisor-backed registration. It is bound to the immutable
  instance ID and key generation. It is invalidated on process restart,
  stop, disable, revocation, or Core runtime recovery.
- **User delegation bearer:** a separate short-lived, one-time credential
  issued by Core for a specific plugin, user, and narrow scope. It is not an
  instance credential and cannot authorize lifecycle operations.

## Restart behavior

The plugin's signing identity persists across ordinary process restarts.
Runtime sessions do not. When a plugin restarts, it receives a fresh
challenge and must register again; only that instance's old runtime bearer
and nonce window are invalidated.

When Core restarts, its in-memory Supervisor registry is rebuilt by
rediscovering and verifying managed processes through the process backend.
Every surviving plugin must complete fresh registration before its API
access is restored. Do not create a new plugin identity merely because Core
or a plugin process restarted.

## Legacy introspection

Static `PLUGIN_CREDENTIALS_JSON` credentials must not be treated as proof
of an instance's identity. The legacy introspection endpoint remains
fail-closed until the Supervisor-backed authentication and authorization
path is fully implemented and tested.

Neither instance nor user-delegation credentials are administrator
credentials. Never expose credentials in URLs, frontend code, logs, or
error responses.
