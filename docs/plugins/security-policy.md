# Plugin Security Policy

## Purpose

Plugins own their business logic and plugin-owned data. Core owns the CMS identity, authorization, domain, post, and other Core data boundaries. A plugin must not bypass those boundaries by issuing database operations directly.

## Required access rules

1. **Plugin-owned data:** a plugin may create its own services and repositories. Those repositories must use the Core-provided, plugin-scoped storage contract. The caller identity is supplied by the trusted plugin runtime, not by a plugin-controlled request parameter.
2. **Core-owned data — reads:** read through explicit Core service contracts. Every read must apply the current user's authorization and data-visibility rules. Read-only does not mean unrestricted.
3. **Core-owned data — writes:** denied by default. A plugin may request a narrowly defined Core operation only when that operation is explicitly exposed, authorized, validated, audited, and safe to retry.
4. **Other plugins' data:** access only through an explicitly exposed service contract of the owning plugin. No cross-plugin table access.
5. **Schema and migrations:** plugins declare their own schema through the Core migration/installation contract. Plugins must not execute Schema facade calls or arbitrary DDL themselves.
6. **Transactions:** Core owns transaction boundaries whenever an operation changes Core data or coordinates Core and plugin data. A plugin cannot make a Core write atomic merely by opening its own transaction.
7. **No bypasses:** direct DB/Schema facades, raw SQL, PDO/mysqli, Core Eloquent models, reflection-based access, dynamic service resolution to bypass allowlists, and direct connection access are prohibited in plugin code.

## Service architecture

A plugin keeps its own domain services and repositories. A plugin repository talks to the Core plugin-scoped storage API for its own data. Plugin domain services call Core business services for Core-owned information or approved state changes.

Example flow:

`PluginController -> PluginDomainService -> PluginRepository -> Core PluginStorage API -> plugin-owned tables`

For Core data:

`PluginDomainService -> allowlisted Core business service -> authorization + validation + audit -> Core data`

The storage API is infrastructure, not a replacement for plugin-owned services or business logic.

## Required controls for Core write operations

Every exposed write operation must:
- have a narrow business-purpose method (never a generic table update);
- derive the acting user and plugin identity from trusted server context;
- authorize the user and plugin for the exact target object;
- validate state transitions and amounts on the server;
- use atomic database operations/locking where required;
- support idempotency for callbacks and retries;
- record an audit event with plugin, user, operation, target, and outcome;
- avoid exposing generic query builders or arbitrary column/table names.

## Enforcement and limitations

Static AST auditing is a useful admission gate, not a PHP sandbox. A plugin loaded in the CMS PHP process can still potentially use reflection, dynamic calls, native extensions, filesystem access, or dependencies to reach process capabilities. Do not describe the static auditor as a hard isolation boundary.

For hostile third-party plugins, use process/container isolation and separate OS/database credentials. Until that exists, only install reviewed plugins from trusted sources and treat the auditor as defense in depth.

## Migration plan

1. Introduce a plugin-scoped storage and migration contract in Core.
2. Register each plugin's owned tables and enforce a namespace/prefix allowlist at the storage boundary.
3. Expose explicit Core read services and narrow Core write operations.
4. Migrate plugins' repositories and migrations to those contracts.
5. Run the static auditor and tests against the migrated plugin source.
6. Keep plugins disabled when audit or runtime contract validation fails.

The current static auditor blocks direct database access, including plugin-owned table access. This is intentional until the plugin-scoped storage/migration API exists; it must not be interpreted as meaning existing plugins are already compatible.
