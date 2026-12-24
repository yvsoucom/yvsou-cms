SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

# Plugin bearer authentication

Core and each plugin communicate over HTTPS. There is no mTLS requirement,
instance ID, or Core-side instance credential manager.

## Two separate credentials

- **Plugin backend bearer:** a long random secret configured in
  `PLUGIN_CREDENTIALS_JSON`. It authenticates the plugin backend when it
  calls Core's introspection endpoint. Keep it server-side and rotate it
  through deployment configuration.
- **User delegation bearer:** issued by Core for a specific plugin, user,
  and narrow scope. It is short-lived and one-time. Core sends it to the
  plugin backend for user-scoped rendering or filter operations.

For introspection, send the plugin backend bearer as `Authorization: Bearer`
and the delegation as `X-User-Delegation` to
`POST /api/v1/plugins/{plugin}/introspect`. Core atomically consumes the
delegation and returns the subject ID, plugin audience, scopes, and expiry.
The plugin must enforce the returned scopes.

Neither credential is an administrator credential. Never expose either in
URLs, frontend code, logs, or error responses.
