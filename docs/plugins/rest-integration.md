SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

# Independent plugin REST integration

Plugins are independent applications with their own runtime, deployment,
configuration, data, frontend, and REST API. Core never loads plugin PHP,
installs packages, or manages plugin processes.

## Configuration and routing

Configure endpoints with `PLUGIN_SERVICES_JSON`, for example:

```json
{"eduplugin":"https://edu.example.com","moneyplugin":"https://money.example.com"}
```

The host of each endpoint must also appear in `REMOTE_API_ALLOWED_HOSTS`.
Only HTTPS URLs are accepted. These values are static routing configuration,
not a database instance registry. No instance IDs, instance lifecycle state,
or per-instance credential manager exist in Core.

Core uses fixed paths only:
- `POST /api/v1/core/shortcodes/render`
- `POST /api/v1/core/filters/apply`
- `GET /api/v1/health`

Redirects are disabled, TLS certificate verification is enabled, JSON response
size is bounded, and failures return a safe shortcode placeholder or the
original filter value.

## User delegation and plugin authentication

Set `PLUGIN_CREDENTIALS_JSON` to a JSON map of plugin slug to a strong,
random backend-only bearer secret. Example (use a generated secret, not this
placeholder):

```json
{"eduplugin":"REPLACE_WITH_RANDOM_SECRET"}
```

When Core calls a plugin on behalf of a logged-in user, it issues a short-lived
(60-second default), one-time delegation token bound to the plugin, user, and
narrow scope. Core sends that token to the plugin as its request bearer.
The plugin backend then calls
`POST /api/v1/plugins/{plugin}/introspect` with its own configured plugin
bearer in `Authorization` and the delegation in `X-User-Delegation`.
Core validates the plugin credential, atomically consumes the delegation,
and returns user ID, plugin audience, scopes, and expiry. The plugin must
enforce those scopes on its own operations. Never expose either credential
to browser JavaScript or logs. Rotate plugin secrets through deployment
configuration.

The introspection endpoint is not a general Core user token and does not
grant admin access. Normal Core user bearer tokens remain separate.

## Health checks

Core checks configured `/api/v1/health` endpoints every minute. Results are
cached briefly in application cache; no plugin instance table or health state
is persisted. Health checks do not launch or recover processes.

## Optional ZIP source scan

Administrators may upload a ZIP for optional static inspection. Core reads
archive entries without extracting them to disk, validates path and size
limits, checks the root manifest, computes a SHA-256 digest, and reports
simple suspicious-function heuristics. It does not install, stage, execute,
or activate the package. Heuristic results are not a malware verdict or
security certification; use a dedicated sandbox and dependency scanner for
production review.

## Rendering integration

Namespaced shortcodes such as `[eduplugin/course-list category="math"]`
are sent to the configured plugin REST endpoint. Plugin filters use
`eduplugin/filter-name` names. Core sanitizes returned HTML and degrades
gracefully when a plugin is unavailable. Core-owned shortcodes and filters
continue to run locally.

Plugin activation remains disabled until plugin-side endpoints and
end-to-end authorization tests are verified.
