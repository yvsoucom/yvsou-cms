SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

# Plugin architecture decision

## Decision

Plugins are independent applications with their own runtime, deployment,
frontend, REST API, configuration, data, and process recovery. Core does not
load plugin PHP, install packages, or supervise processes. There is no Go
Supervisor or Core process manager.

## Core responsibilities

Core provides a small REST integration layer:
- static plugin-slug-to-HTTPS-endpoint configuration (no DB instance registry);
- fixed REST calls for shortcodes, filters, and health checks;
- short-lived user-bound delegation tokens;
- plugin backend authentication for delegation introspection;
- optional ZIP source inspection without extraction or execution.

Core does not maintain plugin instance IDs, per-instance credential records,
instance lifecycle state, or persisted health status. Plugin endpoint and
backend secret configuration are deployment-owned environment settings.

## Authentication

Core-to-plugin user-scoped requests carry a short-lived one-time delegation
bearer. The plugin backend authenticates to Core's introspection endpoint
using its own backend-only bearer credential, then supplies the delegation
token in `X-User-Delegation`. The resulting identity is bound to the plugin,
user, scope, and expiry. This is not an admin token. Never expose credentials
to plugin frontend JavaScript.

## Security boundaries

All remote plugin endpoints must use HTTPS and their exact host must be
listed in `REMOTE_API_ALLOWED_HOSTS`. Redirects are disabled and TLS
verification remains enabled. Only fixed REST paths are called. Remote
failures cannot crash Core rendering: shortcode output degrades to a safe
placeholder and filters preserve their input.

ZIP scanning validates archive paths and expansion limits, reads files
without extraction, and reports heuristic findings only. It never installs
or executes source code. It is not a substitute for sandboxed security review.

## Activation gate

Keep activation disabled until plugin implementations support the documented
health, shortcode, filter, and delegation-introspection contracts and
end-to-end tests verify both REST directions. Runtime lifecycle remains
owned by each plugin's deployment platform.
