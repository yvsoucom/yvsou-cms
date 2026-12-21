SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-FileContributor: Lican Huang
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

# Core Renderer, Namespaced Hooks, and Plugin REST Boundaries

Status: accepted architecture decision for `dev-4`.

## Decision

The built-in `DefaultTheme` is part of Core's page-rendering capability. It is not an independently activatable application plugin and must never be required for a normal Core page to render. Keep the existing default presentation available on fresh installs and when every optional plugin is disabled.

There is no separate user-facing theme subsystem. Core owns the default page shell, page routing, and rendering lifecycle. An application plugin may return page fragments or provide plugin-owned presentation through its REST API, but it does not replace Core's responsibility to render a page.

## Namespaced shortcode and filter domains

Use slash-separated names for plugin-owned hooks:

- `[eduplugin/course-list]`
- `[moneyplugin/account-summary]`
- `eduplugin/course-card` as a plugin-owned filter identifier
- `moneyplugin/account-summary` as a plugin-owned filter identifier

Core-owned shortcodes and filters remain unqualified and are registered only by Core. A plugin namespace is resolved by an explicit plugin registry; never infer a filesystem path or PHP class name from content.

Unknown, disabled, unavailable, or unhealthy plugin shortcodes must fail closed and must not execute local plugin PHP. Rendering should produce a safe, deterministic unavailable placeholder (or preserve the source when configured for editorial preview); it must not silently invoke another plugin's handler.

## REST invocation boundary

Core parses and validates the namespaced shortcode, checks that the plugin is enabled and its isolated runtime is healthy, then calls that plugin's registered REST endpoint through the Core-side service gateway.

The gateway must:
- Resolve the plugin and endpoint from trusted Core-managed registration data, not shortcode attributes or arbitrary URLs.
- Enforce timeouts, response-size limits, content-type validation, and bounded retries only for safe/idempotent requests.
- Send a short-lived, audience-bound user-delegation credential representing the authenticated Core user and requested scopes. Do not expose supervisor credentials, database credentials, or long-lived service secrets to the browser or plugin process.
- Treat plugin output as untrusted content and escape/sanitize it according to the rendering context.
- Return a controlled unavailable result when the plugin is disabled, stopped, unhealthy, times out, or returns an invalid response.

The browser calls Core. Core calls the plugin. If the plugin needs Core data or actions, it calls Core's REST API with a separate short-lived credential/delegation token whose audience is Core and whose subject/scopes preserve the initiating user's authorization context. This is server-to-server communication in both directions; the browser does not receive internal service credentials.

## Filter ownership

A filter executes in the domain that owns it. Core filters execute inside Core. Plugin filters execute inside that plugin's isolated runtime. A plugin must not register PHP callbacks into Core by having Core require files from the plugin directory.

When a plugin needs Core to transform data, Core exposes an explicit, documented Core API or Core-owned filter contract. When Core needs a plugin transformation, Core invokes the plugin's REST endpoint. Do not make a synchronous REST round-trip for every ordinary Core-internal filter callback.

## Migration requirements

1. Keep the built-in default renderer available independently of optional plugin activation.
2. Remove Core boot-time loading/requiring of PHP shortcode and filter files from application-plugin directories.
3. Replace local plugin callback registration with trusted plugin capability/endpoint metadata and the REST service gateway.
4. Support slash-separated plugin shortcode names, including attributes and paired content, with strict parsing and bounded nesting/input sizes.
5. Keep Core-owned shortcodes and filters separate from plugin-owned namespaces.
6. Add tests for default rendering with all optional plugins disabled, namespaced dispatch, disabled/unhealthy plugin behavior, authentication delegation, response validation, and output sanitization.
7. Preserve the `dev-4` branch as the only development target; do not merge to `main` as part of this work.

## Current implementation observations (2026-12-20)

The `dev-4` tree already contains `plugins/DefaultTheme`, its views, an `enabled.flag`, and a feature test asserting it is packaged. Therefore, it has not been deleted from this branch. However, it is still represented as a plugin directory and selected through `config/theme.php`; that does not yet enforce the Core-owned invariant above.

The current plugin shortcode/filter providers scan enabled plugin directories and require PHP files in the Core process. The existing plugin shortcode syntax is colon-separated (for example, `[alpha:greet]`) and handlers are local PHP callbacks. That is not compatible with the isolated REST-only plugin boundary and must be migrated rather than extended.
