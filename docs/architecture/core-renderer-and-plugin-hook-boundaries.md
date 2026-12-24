SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-FileContributor: Lican Huang
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

# Core Renderer and Independent Plugin Boundaries

Status: accepted architecture decision for `dev-4`.

## Core renderer

The built-in `DefaultTheme` is part of Core's page-rendering capability. It
is not an independently activatable application plugin and must never be
required for a normal Core page to render. Keep the existing default
presentation available on fresh installs and when every optional plugin is
unavailable.

Core owns the default page shell, page routing, and rendering lifecycle.
Independent plugins may provide their own complete frontend at their own
deployment origin; this does not replace Core's responsibility to render
Core pages.

## Hook ownership and REST bridge

Core-owned shortcodes and filters execute inside Core and are registered by
Core. Plugin-owned callbacks execute only inside the plugin's independent
runtime. Core never scans plugin directories, loads plugin PHP, or invokes
plugin PHP callbacks.

Core may recognize namespaced shortcode and filter identifiers and call a
fixed REST operation on the configured plugin service. For example,
`[eduplugin/course-list]` is sent to the EduPlugin REST render endpoint;
the plugin executes its own callback and returns JSON. Core sanitizes returned
HTML before inserting it into the page. Plugin filters use a corresponding
REST operation and preserve the original value if the service is unavailable.

The plugin slug-to-endpoint map is static deployment configuration, not a
database instance registry. Core has no instance IDs, instance lifecycle
state, per-instance credential manager, or process supervisor. Only fixed
paths are called; arbitrary URLs supplied by shortcode attributes or users
are never accepted.

## REST authentication

For user-scoped rendering or filters, Core sends a short-lived, one-time
delegation bearer bound to the plugin, user, and narrow scope. The plugin
backend authenticates to Core's introspection endpoint with its own
server-side bearer secret and submits the delegation token. Core returns the
validated subject and scopes. Neither credential is exposed to browser
JavaScript. This is separate from the plugin frontend calling its own API
directly.

## Failure isolation

Plugin startup, runtime, deployment, process recovery, logs, and scaling
belong to the plugin's hosting environment. A failed remote render degrades
to a safe placeholder; a failed remote filter preserves its original value.
Plugin failures must not block Core startup, default rendering, or unrelated
Core features.

## Optional source inspection

Core may accept a ZIP solely for optional static source inspection. It
validates archive limits and manifest metadata, computes a digest, and reports
heuristic findings without extracting, installing, or executing the package.
This scan is not a security certification.

## Migration requirements

1. Preserve `DefaultTheme` as a Core-owned rendering capability.
2. Keep Core callback registration separate from plugin code.
3. Permit only configured, fixed-path REST integration for remote hooks.
4. Keep frontend-backed and backend-only plugins independently deployable.
5. Use short-lived user-bound delegation for Core-to-plugin user operations.
6. Never restore instance registry, instance IDs, per-instance credential
   management, plugin PHP loading, or Core process lifecycle management.
7. Keep `dev-4` as the development target; do not merge to `main` without
   an explicit request.
