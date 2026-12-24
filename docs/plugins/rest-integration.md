SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

# Independent plugin REST integration

## Architecture

Every plugin is a standalone application with its own frontend (when needed),
REST API, runtime, configuration, database, authentication integration, and
deployment. It can run on the same physical server as Core or on a remote
server. A backend-only plugin is equally supported.

Core does not register or identify plugin instances. It does not maintain
plugin endpoints, instance credentials, health status, activation flags, or
plugin-specific routing. It does not call plugin APIs from its PHP process or
proxy browser traffic to plugin servers.

## Browser-to-plugin communication

Core navigation links to the plugin's independently deployed frontend. The
browser calls that plugin's REST API directly. The plugin owns CORS policy,
session handling, CSRF protection, API routing, response validation, and
frontend assets. It must not expose Core administrator credentials or
unrestricted long-lived user tokens to JavaScript.

## Plugin-to-Core communication

A plugin calls Core's generic REST authentication, identity, and permission
APIs when it needs Core-owned user or domain information. Core validates the
user credential and applies its normal permission rules; it does not require
a plugin slug, instance ID, instance secret, or client certificate.

The plugin remains responsible for applying its own business authorization
after validating the Core user identity and relevant permissions.

## Failure isolation

Plugin deployment, runtime, health checks, logs, monitoring, scaling, and
recovery are owned by the plugin's hosting environment. Plugin failures do not
block Core startup or unrelated Core functionality. Plugin-local operations
may continue while Core is unavailable; Core-dependent operations fail
closed and may be retried according to the plugin's own policy.

## Removed Core responsibilities

The Core plugin instance registry, encrypted instance credential storage,
health-check scheduler, server-to-plugin REST gateway, plugin-specific
delegation introspection endpoint, and package staging workflow are retired.
Core-owned shortcodes and filters remain available, but plugin callbacks run
only inside their independent application.
