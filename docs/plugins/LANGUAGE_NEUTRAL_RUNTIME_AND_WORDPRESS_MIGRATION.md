<!--
SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
-->

# Language-neutral plugin runtime and WordPress migration strategy

## Decision

The YVSOU plugin contract is framework- and language-neutral. Laravel is one possible implementation technology, not a runtime requirement. A plugin may use PHP, Node.js, Python, Go, Java, .NET, or another explicitly supported runtime, provided it runs outside the Core process and implements the versioned YVSOU plugin protocol.

Core communicates with a trusted gateway using a stable HTTP/JSON contract. The host supervisor provisions and isolates plugin workloads. Core must not depend on a plugin's language, framework, package manager, or web server.

This document extends, but does not weaken, the security invariants in the REST API plugin contract, isolated runtime lifecycle, runtime deployment architecture, and supervisor control protocol.

## Three compatibility levels

1. **Native YVSOU plugin (preferred):** implements the YVSOU HTTP contract directly in any supported language or framework.
2. **Framework adapter:** translates a framework's lifecycle and extension points to the YVSOU contract. The adapter runs inside the isolated workload, never in Core.
3. **Legacy application compatibility runtime:** runs an existing application/plugin with the framework APIs it expects, inside its own isolated workload. This is a migration bridge, not permission to load legacy code into Core.

A compatibility label is not proof of compatibility or safety. Every workload must pass the same isolation, API authorization, resource-limit, and lifecycle acceptance tests.

## Runtime contract

A plugin package declares a protocol version and an administrator-reviewed runtime profile. It cannot choose arbitrary host commands, container images, UIDs, mount paths, ports, or environment variables.

The runtime exposes private service endpoints through the trusted gateway:

- `GET /_yvsou/health`: protocol version, plugin ID, deployment generation, and readiness only. No secrets or environment dump.
- `GET /_yvsou/manifest`: validated public capabilities and UI contribution metadata.
- `POST /_yvsou/hooks/{hook}`: optional, explicitly declared hook invocation.
- Plugin-owned API routes: namespaced under the plugin ID and versioned. User requests carry the existing Core user bearer token; Core authenticates and authorizes before forwarding.
- Optional event-consumer endpoint: receives only explicitly subscribed, schema-validated events through a separate bounded delivery mechanism.

The gateway resolves destinations only from the verified Core registry. It never accepts a destination URL, host, port, or proxy target from a browser, manifest, or plugin response. Strip hop-by-hop headers, Core cookies, and unrelated credentials. Apply request-size, timeout, concurrency, and response-size limits.

A plugin may declare capabilities, routes, menu entries, shortcodes/blocks, and frontend assets as data. Executable PHP/JS templates are not evaluated by Core. UI contributions use a constrained schema or separately sandboxed frontend assets with a strict content-security policy. Core remains the authority for navigation visibility and authorization.

## WordPress plugin migration

WordPress plugins are not generally standalone packages. Many depend on WordPress functions, global hooks, $wpdb, options, user/session APIs, cron, uploads, admin screens, and assumptions about WordPress tables. Copying a WordPress plugin directory into YVSOU will not make every plugin work unchanged.

Use a staged migration path:

1. **Inventory:** inspect WordPress/PHP requirements, hooks, shortcodes, REST routes, database tables, cron tasks, file uploads, external services, and dependencies.
2. **Classify:** separate portable business logic from WordPress-specific APIs and lifecycle behavior.
3. **Port business logic:** move domain logic into a plugin-owned service layer and replace WordPress user/content access with authorized YVSOU Core REST API calls.
4. **Own plugin data:** create plugin-specific migrations and tables in the plugin database. Migrate only plugin-owned data. Map Core object references using stable Core IDs; never copy or directly query Core tables.
5. **Adapt presentation:** map shortcodes, blocks, widgets, and admin pages to declared YVSOU UI contributions. Do not execute WordPress PHP templates in Core.
6. **Validate:** test authentication, object permissions, data ownership, migrations, jobs, uploads, outbound network policy, and disable behavior before activation.

### WordPress compatibility runtime

For plugins where a full port is not immediately practical, a future optional WordPress-compatibility runtime may provide a deliberately limited WordPress API surface inside the isolated plugin workload. It must never bootstrap inside the Core Laravel process.

The compatibility runtime must:
- be version-pinned and maintained independently of Core;
- run under a distinct unprivileged identity/container per plugin (or equivalent isolation);
- expose only an allowlisted subset of WordPress APIs and hooks;
- map user and content operations to Core REST APIs, not Core SQL tables;
- direct plugin-owned tables to that plugin's dedicated database;
- disable or replace APIs that expose filesystem paths, process execution, arbitrary database access, unrestricted HTTP requests, or cross-plugin data;
- isolate uploads and scheduled jobs;
- reject unsupported APIs rather than silently emulate unsafe behavior.

Some plugins will require substantial porting or will be incompatible. Do not promise universal drop-in compatibility. A complete WordPress installation embedded per plugin is a possible legacy migration profile, but it is heavier, must be separately patched, and must not become an authority over YVSOU users or Core data.

## Runtime profiles and deployment

Runtime profiles are selected from a Core-maintained allowlist, for example:
- `php-fpm` for isolated PHP workloads;
- `node` for Node.js services;
- `python` for Python services;
- `oci-container` for a pinned, administrator-approved container image.

The package cannot provide a custom runtime image or launch command. Each profile defines immutable runtime versions, filesystem mounts, network policy, resource limits, health protocol, and patch lifecycle. Unsupported profiles fail closed.

A shared runtime process for unrelated plugins is not an acceptable default: compromise could cross plugin boundaries. Any future multi-plugin worker pool requires a separately reviewed model proving equivalent per-plugin filesystem, memory, credential, and network separation.

## Migration tooling

Build a repeatable toolchain rather than hand-porting every plugin:
- package scanner and dependency inventory;
- WordPress API usage report with supported / adapter-required / unsupported classifications;
- manifest generator for YVSOU capabilities and UI contributions;
- plugin-owned schema and data migration scaffolding;
- Core REST API client libraries for supported languages;
- compatibility test harness and isolated staging runner;
- migration report listing manual work and unsupported behavior.

The scanner is an inventory and policy aid, not a sandbox or proof that code is safe. Never execute an uploaded plugin to discover its behavior inside Core.

## Rollout order

1. Finalize the language-neutral protocol and manifest schema.
2. Implement and deploy one secure runtime profile end-to-end, initially isolated PHP, because the existing EduPlugin is PHP.
3. Port EduPlugin as the first reference plugin using its own database and Core REST APIs.
4. Add the WordPress API inventory tool and a small, explicit compatibility subset based on real migration needs.
5. Add Node.js and Python profiles after the supervisor and gateway are proven.
6. Migrate MoneyPlugin only after the runtime, secret broker, payment webhook controls, and idempotency/reconciliation design are ready.

Until the supervisor, gateway, secret broker, isolated migration runner, and acceptance suite are deployed, all plugin activation remains blocked. Supporting multiple languages does not justify weakening the isolation boundary.
