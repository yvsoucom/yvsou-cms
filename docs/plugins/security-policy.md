<!-- SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd. -->
<!-- SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary -->

# Plugin Security Policy

## Required access rules

1. **Plugin-owned data:** plugins use their own services and repositories. Repositories receive a Core-created `App\\Services\\Plugins\\PluginStorage` scoped to that plugin. It prefixes and restricts table access to that plugin's namespace.
2. **Core-owned data — reads:** read through explicit Core business-service contracts only. Every service must apply the current user's authorization and visibility rules. There is no generic Core table/query API for plugins.
3. **Core-owned data — writes:** denied by default. A write is possible only through a narrow Core business operation explicitly exposed for that purpose, with authorization, validation, audit logging, transaction control, and idempotency where needed.
4. **Other plugins' data:** access only through an explicitly exposed service contract of the owning plugin.
5. **Schema and migrations:** plugin migrations use Core's `PluginSchema` contract. It prefixes table names and limits create/drop/check operations to the plugin namespace. Direct Schema/DB/PDO access is rejected by the source auditor.
6. **No bypasses:** direct DB/Schema facades, raw SQL, PDO/mysqli, Core Eloquent models, reflection-based access, dynamic service resolution to bypass allowlists, and direct connection access are prohibited in plugin code.

## Service architecture

Plugin business logic remains in plugin services and repositories:

`PluginController -> PluginDomainService -> PluginRepository -> Core PluginStorage -> plugin-owned tables`

For Core data:

`PluginDomainService -> explicit Core business service -> authorization + validation + audit -> Core data`

The storage API is not a generic Core data API. Plugin code must never choose a Core table name or receive an unrestricted Core query builder.

## Enablement and installation gate

Core audits every PHP file in a plugin before enablement, provider registration, and plugin installation migrations. A failed or incomplete audit blocks the operation. The audit runs again at boot before a provider is loaded, so editing an enabled plugin after installation does not bypass the gate.

## Important security boundary

Static AST auditing and in-process storage wrappers are defense-in-depth controls for trusted extensions, not a PHP sandbox. PHP code loaded into the Core process may attempt reflection, dynamic calls, native extensions, filesystem access, or other process capabilities. Hostile third-party plugins require process/container isolation and separate OS/database credentials. Until that exists, install only reviewed plugins and do not describe the auditor as hard isolation.

## Migration requirements

- Each plugin gets a unique normalized table prefix.
- A plugin migration may create/drop/check only its own prefixed tables through `PluginSchema`.
- Core runs migrations only after a successful full-source audit.
- Never rewrite migration source files to inject prefixes; use the runtime contract.
- Existing plugin tables and financial records must be preserved during migrations. Use explicit backfills, reconciliation, backups, and rollback plans.


### Provider integration

A plugin provider opts in by implementing the Core interface. Core constructs and supplies the capability before the provider's `register()` method runs:

```php
final class ExampleServiceProvider extends ServiceProvider implements PluginCoreAccessAware
{
    private ?PluginCoreAccess $coreAccess = null;

    public function setPluginCoreAccess(PluginCoreAccess $access): void
    {
        $this->coreAccess = $access;
    }

    public function register(): void
    {
        $access = $this->coreAccess;
        $this->app->singleton(ExampleService::class,
            fn () => new ExampleService($access)
        );
    }
}
```

The plugin service should retain this capability rather than resolving the Core registry or constructing a capability itself. The auditor blocks direct construction, registry injection, registry static access, and class-constant/container resolution of these internal capability classes.
