# Plugin Core Data Access Policy

## Mandatory architecture

Backend plugins run as independent processes. A plugin must never be loaded as PHP code into the Core Laravel process.

- Core owns users, authentication, permissions, domains, posts, and all Core business rules.
- Each plugin owns its business logic, process, database, database credentials, migrations, and backups.
- Vue and plugins use the same Core REST API and the same user-token format.
- Public plugin endpoints may be called without a token only when explicitly declared public.
- Protected plugin operations require the user's Core bearer token. The plugin validates the token with Core REST APIs and applies its own resource-level authorization.
- Core-owned reads and writes are performed only through documented, versioned Core REST endpoints. Plugins must not import Core PHP classes, models, services, or database connections.
- Core checks the plugin's enabled/available state at its gateway before routing requests. Disabled plugins are not routed to.
- No general-purpose plugin token is required for ordinary user or public requests. Infrastructure credentials used by a deployment agent to provision a remote process are control-plane secrets, not user-facing plugin API credentials.

## Database ownership

Each plugin has a dedicated database or isolated SQLite file. It receives credentials that can access only that plugin's database.

- Core database credentials are never given to plugins.
- Plugin database credentials are never shared between plugins.
- Plugin migrations run against the plugin database, never against Core's default connection.
- A plugin may store Core identifiers (such as `core_user_id`) as opaque references. It must not copy Core authentication secrets, roles, permissions, or private profile data into its database.
- Core does not directly query or modify plugin-owned business tables.
- Disabling a plugin stops its process but retains its database.
- Uninstalling a plugin retains its data unless an administrator separately confirms permanent data deletion.

## Credential provisioning

The Core Plugin Manager provisions a plugin database during installation and stores its connection secret in an OS- or orchestrator-managed secret store.

- Never put passwords in source code, plugin manifests, browser responses, command-line arguments, or logs.
- For same-host deployments, use a protected secret file or systemd/Docker secret with filesystem permissions limited to the plugin's operating-system identity.
- For remote deployments, use a deployment agent or secret manager over an authenticated control plane. Do not send database passwords through normal plugin REST requests.
- Rotate/revoke credentials when a plugin is removed, compromised, or re-provisioned.
- SQLite isolation relies on separate files, directory permissions, and separate process identities rather than database usernames.

## API and authorization rules

- Public endpoints are opt-in and return only public data.
- Protected endpoints require a valid Core user token.
- A plugin must not trust a client-supplied `user_id`, role, permission, or ownership claim. Resolve the actor through Core using the supplied bearer token.
- Core remains authoritative for Core-owned resource visibility and permission decisions.
- A plugin remains authoritative for access to its own records, including tenant, student, teacher, and record ownership checks.
- Forward the user's bearer token only over HTTPS and never persist or log it.
- The Core gateway routes only to registered, enabled plugin services. It must not accept a backend URL supplied by the browser.

## Audit and isolation

Plugin packages are audited before installation, enablement, and upgrade. Audits cover source code, dependencies, manifests, migrations, database access, API exposure, and process configuration.

Static analysis is only a guardrail, not a sandbox. Strong isolation requires a separate OS identity/container, restricted filesystem access, restricted network access, resource limits, and database credentials scoped to that plugin.

## Migration from the legacy in-process plugin system

The existing legacy loader, plugin route inclusion, and plugin migrations against Core's default database are transitional and do not satisfy this policy. They must not be treated as the final plugin runtime.

A plugin is not production-ready under the isolated architecture until:
1. It has an independent runtime entry point and health endpoint.
2. Its routes are served by that process and exposed through the Core gateway/reverse proxy.
3. Its database has been provisioned separately.
4. Its migrations run using only its own database credentials.
5. It uses Core REST APIs for Core-owned data and permission checks.
6. Installation, enablement, disablement, upgrade, and uninstall lifecycle tests pass.

See [Plugin Runtime and Database Provisioning](plugin-runtime-architecture.md) for the runtime contract and rollout plan.
