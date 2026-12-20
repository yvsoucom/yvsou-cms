<!--
SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
-->

# Plugin isolation and REST API contract

Implementation specifications: [runtime deployment profiles](./PLUGIN_RUNTIME_DEPLOYMENT.md), [supervisor control protocol](./SUPERVISOR_CONTROL_PROTOCOL.md), and [isolated lifecycle](./ISOLATED_RUNTIME_LIFECYCLE.md). These documents define target contracts; they do not mean the supervisor or runtime is already implemented.

## Runtime boundary

Application plugins are independent API clients. They must not register Laravel service providers, routes, middleware, event listeners, policies, commands, or bindings in the Core process. Core does not load application-plugin PHP providers or `routes/api.php` files.

The Core REST API is the only supported boundary for Core-owned data and operations. The browser authenticates the user to Core, but must never forward the user's ordinary Core bearer token to a plugin process. User-driven plugin operations use the two-stage, Core-issued delegation contract in [plugin delegation and cross-server identity](./PLUGIN_DELEGATION_AND_IDENTITY.md): a short-lived, single-use, plugin-audience-bound handoff is redeemed directly by the plugin server using its independently provisioned runtime identity; the resulting short-lived Core-API delegation is bound to the user, plugin principal, runtime generation, credential version, approved scopes, and optional domain context. The plugin server proves its identity on every Core API request. Core rechecks current user authorization and object-level permissions for every operation. Do not invent plugin-selected scopes or forward ordinary user API tokens. Until the runtime identity and delegation endpoints are implemented and tested, plugin-to-Core user delegation is unavailable and the plugin must fail closed. Core remains responsible for authentication, authorization, ownership checks, validation, and business rules.

A plugin's own backend must run as a separate process/service if it contains executable server-side code. A plugin running in the Core PHP process is not sandboxed: PHP code can potentially access the Core filesystem, container, environment, and database even if it is told to use HTTP APIs. Code review alone is not a substitute for process isolation.

## Database ownership

Each plugin backend must use a dedicated database and dedicated credentials:

- SQLite: one private database file per plugin, outside public web roots. Core reserves the path only; the isolated runtime must create and own the file under its plugin OS identity.
- MySQL/MariaDB: a separate database/schema and a distinct restricted database user for each plugin.
- A plugin may read and write only its own database.
- Core-owned data is accessed through Core REST APIs, never direct SQL, Eloquent models, or Core internal services.
- Plugin credentials are installation/runtime configuration, never part of `plugin.json`, source control, frontend assets, or logs.
- Plugin migrations must run explicitly against that plugin's connection. Never run plugin migrations with the default Core connection.
- Disabling a plugin preserves its database. Removing plugin code must not silently delete plugin data.

Database provisioning must use credentials supplied by the administrator/installer. Do not assume the Core database account has permission to create databases or users.

## Core-side database registry

Core now provides an administrator-only database setup form for each application plugin:

- SQLite reserves a path beneath the administrator-provisioned `PLUGIN_RUNTIME_SQLITE_ROOT` outside the Core application tree. The supervisor creates and owns the per-plugin directory and database under that plugin's OS identity. Core does not create, open, chmod, chown, or migrate these files.
- MySQL/MariaDB requires a pre-created database and restricted plugin-specific database user. Core validates the submitted configuration and stores it encrypted, but deliberately does not connect to the plugin database. The isolated plugin runtime must verify connectivity from its own execution boundary before activation.
- Connection details are stored in the Core registry table `plugin_database_connections`; the complete connection payload, including the password, is encrypted with the Laravel application encryption key. `credential_version` increments atomically on every configuration change, and `verified_at` is cleared. It remains null until a future isolated runtime verifies the connection. Core never loads these details into a Laravel database connection.
- The public manifest contains no database settings. Passwords are never returned to the plugin manager view. Core currently has no credential read/decrypt/export API; credential delivery is not implemented.
- The registry is connection metadata only; plugin business data remains in the plugin-owned database. MySQL hostnames and IP literals are configuration values, not permission to reach arbitrary networks: the isolated runtime must apply an administrator-managed outbound network policy, block cloud metadata and host control-plane endpoints, and restrict each plugin to its approved database destinations.
- Disabling or deleting plugin code does not delete the plugin database or its registry record.

This is database provisioning/configuration, not runtime isolation. Core does not yet launch plugin services or safely execute plugin migrations. Do not run uploaded plugin migration PHP inside the Core process: a migration is executable code and could explicitly open the Core connection. Plugin migrations must be applied by the plugin's isolated runtime/deployment process. Plugin activation remains blocked even after database configuration until a separately deployed and verified runtime exists.

## Manifest

The public `plugin.json` is descriptive metadata only. It may declare name, version, type, compatibility, and required capabilities. It must never contain database passwords, API tokens, or other secrets. A manifest declaration does not grant access to Core data. Only `type: plugin` is eligible for activation. Legacy `type: theme` packages are inert and must be migrated to the plugin contract; there is no theme/provider/view-loading exception.

## Current migration status

The default public presentation is Core-owned. Core resolves its own Blade views under `resources/views`; it does not prepend plugin view directories, require plugin `functions.php`, or publish plugin theme assets. Theme switching and theme provider registration have been removed. The historical `plugins/DefaultTheme` package has been retired; its default public presentation is maintained directly by Core. There is no runtime theme package or theme activation mechanism.

The Core upload path now only extracts and validates plugin files; it no longer runs migrations or rewrites migration source. Plugin activation is deliberately blocked for every plugin until an external isolated runtime and runtime verification lifecycle are implemented. Application-plugin PHP providers and dynamic plugin API route files are not loaded by Core. No theme runtime exists in Core. The former DefaultTheme presentation has been consolidated into Core-owned `resources/views` and `resources` assets. A manifest with `type: theme` is not an activation exception and cannot be enabled. Third-party presentation extensions must use a future constrained presentation contract; they must not supply executable Blade/PHP templates to Core.

Existing EduPlugin and MoneyPlugin are legacy in-process Laravel plugins and are not yet compliant with this contract. They must remain disabled until their backend code is moved to an isolated runtime, their data is migrated to plugin-owned databases, and their Core interactions are replaced with REST API calls. Their current code must not be treated as isolated merely because a separate database is configured.
