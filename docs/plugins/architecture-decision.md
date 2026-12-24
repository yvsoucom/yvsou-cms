SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

# Plugin architecture decision

## Decision

Plugins are completely independent REST applications. Core does not register,
identify, install, activate, route to, monitor, or manage plugin instances.
Core does not need plugin names, instance IDs, plugin credentials, plugin
health endpoints, or plugin-specific lifecycle state.

A plugin may run on the same physical server as Core or on a remote server.
Its frontend, REST API, runtime, configuration, database, authentication
integration, deployment, logs, health checks, scaling, and recovery belong to
that plugin. A plugin can start and perform its local work while Core is
unavailable.

## Core responsibilities

Core provides generic user authentication, authorization, permission, and
REST APIs. It does not know which plugin is calling those APIs and does not
maintain plugin-specific trust or lifecycle records.

Core's frontend links to a plugin's independently deployed frontend. The
browser communicates directly with that plugin's REST API. Core does not
proxy plugin traffic or execute plugin PHP, JavaScript, routes, migrations,
shortcodes, or filters.

## Plugin responsibilities

Each plugin owns its own frontend and backend API. It validates user
credentials or delegated user context using Core's documented generic
authentication APIs, then applies its own authorization rules. It owns
plugin-specific failures and operational recovery.

A plugin may have no frontend at all. Such a plugin remains a standalone
backend REST service and can be operated through its own deployment and API
interfaces. No browser pairing or Core registration flow is required.

## Communication and security

- Browser-to-plugin calls go directly to the plugin's HTTPS REST endpoint.
- Plugin-to-Core calls use Core's normal documented REST authentication and
  permission APIs.
- Core user credentials must be scoped and protected; plugins must not receive
  administrator credentials or unrestricted long-lived tokens.
- Remote connections use HTTPS with normal server-certificate and hostname
  validation.
- No mTLS, client certificates, plugin instance bearer, pairing protocol, or
  Core-managed plugin secret is required.
- Plugins must keep their own server-side secrets out of browser code, URLs,
  logs, and error responses.

## Failure isolation

A plugin outage, invalid configuration, failed deployment, compromised
runtime, or broken release is handled on that plugin's side. It must not
prevent Core from starting or serving unrelated users and applications.
Core's own authentication and REST APIs remain independent of plugin runtime
availability.

## Migration status

Core-side plugin instance registration, instance credentials, health polling,
server-to-plugin gateway routing, plugin-specific delegation introspection,
and Core-side package staging are being retired. Historical migrations are
retained for upgrade compatibility; unused registry data will be removed by
a follow-up migration.

Plugin shortcode and filter callbacks must run inside their independent
application. Core-owned shortcodes and filters continue to run normally.
