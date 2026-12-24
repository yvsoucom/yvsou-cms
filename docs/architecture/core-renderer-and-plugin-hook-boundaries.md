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

There is no separate user-facing theme subsystem. Core owns the default page
shell, page routing, and rendering lifecycle. An independent application may
provide its own complete frontend at its own deployment origin; it does not
replace Core's responsibility to render Core pages.

## Hook ownership

Core-owned shortcodes and filters execute only inside Core and are registered
by Core. Plugin-owned shortcodes and filters execute only inside that plugin's
own runtime. Core never scans plugin directories, loads plugin PHP files,
dispatches namespaced plugin hooks, or makes server-side REST round trips for
plugin hook callbacks.

A plugin must not register PHP callbacks into Core. Its frontend and backend
own their own extension points and business logic. Unknown plugin hook names
remain outside Core's renderer and filter pipeline.

## REST and browser boundary

Core navigation may link to a plugin's independently deployed frontend. The
browser calls that plugin's REST API directly. Core does not proxy plugin
traffic, resolve plugin endpoints, or route requests through a Core-side
plugin gateway.

When a plugin needs Core-owned user, domain, or permission information, its
backend calls Core's generic REST APIs using an appropriately scoped user
credential. Core authenticates the user and applies its normal permission
rules without identifying the calling plugin. Do not expose administrator
credentials or unrestricted long-lived user tokens to plugin JavaScript.

## Failure isolation

Plugin startup, runtime, health checks, logs, deployment, and recovery belong
to the plugin's hosting environment. Plugin failures must not block Core
startup, default rendering, or unrelated Core features. Core-dependent
operations fail closed when Core is unavailable; plugin-local work can
continue independently.

## Migration requirements

1. Preserve `DefaultTheme` as a Core-owned rendering capability.
2. Keep Core shortcode and filter registration separate from plugin code.
3. Remove plugin-specific registration, credentials, health polling, gateway
   routing, and package staging from Core.
4. Keep frontend-backed and backend-only plugins independently deployable.
5. Use Core's generic REST authentication and permission APIs for Core-owned
   identity and data; do not require plugin instance identity.
6. Keep `dev-4` as the development target; do not merge to `main` without
   an explicit request.
