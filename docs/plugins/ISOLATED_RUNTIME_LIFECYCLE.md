<!--
SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-FileContributor: Lican Huang
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
-->

# Isolated plugin runtime and migration lifecycle

## Status

This document defines the implementation contract. It does not claim that a process supervisor, runtime gateway, credential broker, or isolated migration runner already exists.

Until every activation prerequisite below is implemented and verified, application-plugin activation must remain blocked. A database registry entry or successful database connection is not runtime verification. Core stores encrypted connection settings but must not open plugin database connections; connectivity verification belongs to the isolated runtime and its trusted control channel.

Implementation companion specifications: [host deployment profiles](./PLUGIN_RUNTIME_DEPLOYMENT.md) and [supervisor control protocol](./SUPERVISOR_CONTROL_PROTOCOL.md). Both are specifications only; neither claims that the corresponding runtime components are implemented.

## Security invariants

1. Core executes Core-owned PHP only. It never includes, requires, autoloads, evaluates, or invokes third-party plugin PHP, providers, route files, commands, jobs, event listeners, Blade templates, or migrations.
2. Every application plugin backend runs outside the Core PHP process, under a distinct unprivileged OS identity and an enforceable filesystem, network, and process boundary. A separate PHP-FPM pool alone is insufficient unless OS permissions and reachable secrets are independently restricted.
3. A plugin process receives only its own database credentials and minimum runtime configuration. It never receives Core database credentials, the Laravel application key, Core environment files, unrestricted filesystem access, Docker socket access, host control sockets, or another plugin's secrets.
4. Core-owned data and operations are available only through versioned Core REST APIs. Core independently authenticates the existing user bearer token and enforces object-level authorization on every request. Plugin identity is not a substitute for user authorization.
5. A plugin is routable only when its package identity, database, runtime identity, runtime health, and protocol compatibility have all been verified for the current deployment generation.
6. Disable removes the plugin from routing before stopping its process. Disable and code removal preserve plugin-owned data unless a separately authorized data-destruction operation is explicitly introduced.
7. All lifecycle transitions fail closed. Missing, stale, ambiguous, or unverifiable state means not routable.

## Lifecycle state model

Keep installation, database provisioning, runtime deployment, and activation as separate state dimensions. Do not represent all of them with a single enabled flag.

Suggested persisted lifecycle values:

- Package: absent, staged, validated, removed.
- Database: unconfigured, configured, verified, unavailable.
- Runtime: absent, provisioning, starting, healthy, unhealthy, stopping, stopped.
- Activation: disabled, activation_pending, active, disable_pending, failed.

Core computes routing eligibility from authoritative persisted state. A plugin is eligible only when all of these are true:

- package manifest and package digest are validated;
- the manifest declares the supported application-plugin contract and API protocol version;
- the dedicated database is verified and its credential version matches the runtime deployment;
- an isolated runtime is provisioned for the same plugin ID and deployment generation;
- the runtime proves possession of a short-lived verification challenge through the trusted local control channel;
- runtime health and protocol compatibility checks pass;
- administrator activation has completed successfully.

A filesystem enabled flag, manifest field, database record, or plugin-supplied HTTP health response alone must never authorize routing.

## Core-side runtime registry (implemented, not a supervisor)

Core persists a separate `plugin_runtime_deployments` row per plugin. It records desired and observed state, a monotonically increasing deployment generation, package digest, supervisor instance identity, protocol version, runtime identity, database credential version, and verification timestamps/expiry. New rows default to disabled/absent with no package or runtime proof.

A database credential update atomically increments the deployment generation, binds the new credential version, forces desired state to disabled, marks observed state unknown, and clears supervisor/runtime identity and all verification timestamps. This prevents an old runtime proof from surviving credential rotation. Plugin code removal also increments the generation, forces the registry to disabled/unknown, and clears runtime identity and verification timestamps before deleting files; the plugin-owned database configuration and data remain preserved.

The Core registry currently exposes credential-change invalidation, code-removal invalidation, and a read-only verification predicate. It has no API or service method that can mark a runtime healthy, populate supervisor identity, or activate a plugin. Those fields must only be populated by a future authenticated supervisor adapter after protocol and challenge verification. The registry is therefore lifecycle bookkeeping, not proof that a supervisor or runtime exists. Plugin activation remains blocked.


### Core supervisor adapter boundary (implemented, unavailable by default)

Core now defines a typed supervisor client contract and a request value object that allowlists only fixed lifecycle operations and validates plugin IDs, package digests, generation values, idempotency keys, manifest digests, and verification challenges. The application container binds this contract to an unavailable implementation. Calls return an explicit unavailable outcome; they cannot report success or authorize routing.

Database credential delivery is intentionally excluded from the Core request contract until envelope encryption, pinned supervisor encryption keys, and secret-safe transport are implemented. No Unix-socket transport, signature verification, challenge-consumption ledger, supervisor daemon, or runtime gateway is implemented by this adapter. Replacing the unavailable binding is a security-sensitive change and must not be done until those controls and their integration tests exist.

### Supervisor trust prerequisites (not yet implemented)

The control protocol's transport and message-authentication requirements are specified in [SUPERVISOR_CONTROL_PROTOCOL.md](./SUPERVISOR_CONTROL_PROTOCOL.md). In particular, Unix peer credentials authenticate the Core caller to the supervisor, while a separately pinned supervisor signing key authenticates responses to Core. Neither check substitutes for the other. Credential payloads require envelope encryption to a separately pinned supervisor encryption key.

Core now has a durable `plugin_runtime_challenges` ledger. It issues 256-bit random challenges scoped to plugin ID, generation, package digest, and credential version; stores only the SHA-256 hash; caps lifetime at 60 seconds; and atomically consumes a matching, unexpired challenge once. Wrong-scope, expired, malformed, and replayed challenges fail. This service is not connected to the unavailable supervisor client and cannot write runtime health or activation state. The challenge ledger is replay-protection infrastructure only, not an implemented trust path.

Pinned supervisor signing-key material and key-version records are intentionally not stored in the Core database. The protocol requires administrator-managed, root-owned deployment configuration and out-of-band rotation; Core must never accept a key introduced by a supervisor response. Signed-response verification, trusted-key loading, request/response correlation, and the integration that consumes a challenge only after successful signature verification remain unimplemented. A future adapter must reject unknown keys, invalid signatures, stale generations, mismatched request correlation, expired/replayed challenges, and ambiguous supervisor outcomes.

## Runtime deployment boundary

The runtime supervisor is a Core-host control-plane component, not plugin code. It must:

- provision a distinct unprivileged OS identity or an equivalently strong container boundary per plugin;
- pin the executable/runtime image and plugin package digest for each deployment generation;
- mount only the plugin's own code and explicitly allowed writable directories;
- mount no Core application source, Core storage, Core environment file, host credentials, or other plugin directories;
- deliver plugin database credentials through a protected local secret channel, never command-line arguments, environment variables visible to other processes, plugin manifests, browser responses, or logs;
- deny access to the container runtime socket and host control interfaces;
- enforce CPU, memory, process-count, disk, and request limits;
- restrict outbound network access by default and allow only explicitly configured destinations;
- expose the plugin service only on a private transport reachable by the Core gateway;
- record deployment generation, package digest, runtime identity, start/stop outcome, and health transitions without recording secrets.

The first supported deployment is a single Core installation with a supervisor on the same host, reached through a protected Unix socket. Do not implement remote runtime federation or a distributed identity protocol in this phase. If remote plugin hosting becomes a real requirement later, add authenticated transport as a separate, explicitly scoped extension.

The supervisor must not execute a plugin-provided shell command or arbitrary deployment script with Core privileges. Runtime launch configuration is generated from Core-owned policy and validated manifest metadata.

## Runtime verification and routing

Use a Core-generated, unpredictable, single-use challenge with a short expiry. Deliver it only over the trusted supervisor control channel. The runtime proves its deployment identity and challenge possession over that channel. Core records a verification result bound to:

- plugin ID;
- deployment generation;
- immutable package digest;
- runtime identity;
- database credential version;
- protocol version;
- verification timestamp and expiry.

A restart, package update, credential rotation, runtime replacement, or generation change invalidates previous verification. Health checks must not extend verification indefinitely. Failed or expired verification removes the plugin from routing.

The gateway resolves destinations from Core's trusted runtime registry, never from a URL supplied by a browser, plugin manifest, request header, or plugin response. It must prevent SSRF, arbitrary host/port selection, path traversal, and forwarding of Core cookies or unrelated authorization headers.

For user-initiated calls, Core remains the authentication and authorization authority. Preserve the authenticated user identity across the Core-to-plugin request and plugin-to-Core REST calls, but do not expose Core administrator credentials, the application key, or unrestricted service credentials to plugin code. Core must validate the user and the calling plugin for each Core API operation and apply its normal object-level authorization. Use a short-lived, plugin-scoped request credential or an equivalent trusted gateway context rather than forwarding an unrestricted Core credential.

Public plugin routes, if supported, must be explicitly declared, independently rate-limited, and must not inherit authenticated user context. A plugin cannot make a route public merely by declaring it in its own manifest.

Removed plugin database configurations remain encrypted and plugin-owned database data is preserved. When code is removed or a package is replaced, Core marks the retained credential record as requiring administrator reconfirmation. The encrypted credentials and database data remain stored, but the plugin is reported as not configured and the isolated runtime must not receive those credentials until an administrator saves the database settings again. The admin plugin manager surfaces configurations whose plugin code is absent as orphaned records for operator visibility; it does not expose credentials or connect to those databases.

## Core package upload and removal safeguards

The Core upload endpoint accepts a ZIP package only as inert data; it does not execute plugin PHP or run plugin migrations. Before extraction it validates a single top-level plugin directory, a matching `plugin.json` name and `type: plugin`, normalized relative paths, duplicate/case-colliding paths, Unix special-file and symlink modes, entry count, per-file and aggregate expanded size, and a compression-ratio ceiling.

Validated packages are extracted into a private, randomly named staging directory under the canonical plugins filesystem. The completed package is published with a same-filesystem atomic rename only after its manifest has been validated. Failed extraction or validation removes the staging directory. Existing plugin directories are not overwritten; remove the old package first and upload the new package as a separate operation. If a PHP worker is terminated before cleanup runs, the next upload scans only application-generated `.install-<32 hex>` directories older than 24 hours. It deletes a candidate only when it is still a direct child of the canonical plugin root and its tree contains no symlinks or special files; recent or unsafe candidates are left untouched for operator inspection.

Upload, code removal, and database credential configuration share the same exclusive process lock under `storage/app/private/plugin-install-locks/`. The lock path is checked against symlinks and canonicalized inside the private application directory. This prevents a credential update from validating a plugin manifest and then writing a database registry entry after a concurrent removal. Credential versions are incremented with a single database-side arithmetic update rather than a read/increment/write sequence; every update clears runtime verification and increments the deployment generation. Before publishing a package or deleting installed code, Core increments the deployment generation and clears prior runtime identity/verification. This is a deny-first safeguard, not a substitute for stopping an external runtime: the supervisor is not implemented, so all plugins remain disabled. Operators must prevent out-of-band filesystem modifications while lifecycle operations are running.

Core reserves SQLite paths only beneath the administrator-provisioned `PLUGIN_RUNTIME_SQLITE_ROOT`, which must be outside the Core application tree. The supervisor creates a direct per-plugin child directory and owns it as the isolated plugin OS identity. This directory ownership is required for SQLite database writes and WAL/SHM sidecars. Core never creates or chmods the runtime root, plugin directory, or database file, and never opens the database. Existing plugin directories must be real direct children of the configured root; existing database paths must be regular, non-symlink files with a single hard link. Missing runtime root configuration or an unsafe path causes SQLite configuration to fail closed. The ZIP validator deliberately rejects archives with multiple top-level roots or root-level files. Package producers should create archives in the form `PluginName/plugin.json`, `PluginName/...`. ZIP uploads are limited to 2,000 entries, 50 MiB per file, 100 MiB total expanded content, and a 200:1 maximum compression ratio for files larger than 1 MiB.

## Plugin-owned migration lifecycle

Plugin migration code is executable untrusted code and must never run in Core. The migration runner executes inside the plugin's isolated deployment boundary, with only:

- the plugin package version and digest being migrated;
- the plugin's own database endpoint and credentials;
- a plugin-owned migration ledger;
- bounded execution time, memory, disk, and process resources.

It must not receive the Core database connection, Core application key, Core environment file, or credentials for another plugin.

Migration sequence:

1. Stage and validate the plugin package without executing PHP.
2. Provision or verify the dedicated plugin database and restricted account.
3. Deploy a disabled isolated migration-runner instance for the exact package digest.
4. Verify runtime identity and database identity over trusted channels.
5. Acquire a per-plugin migration lock to prevent concurrent migration runs.
6. Verify that the connected database is the registered database for this plugin; reject unexpected database/schema identities.
7. Read the plugin-owned migration ledger and calculate pending migrations from the immutable package.
8. Run each migration in order, recording its identifier, package digest, checksum, start/end status, and timestamp in the plugin database.
9. Stop on the first failure. Never continue with later migrations after a failed migration.
10. Run plugin-specific schema/health checks and verify the resulting migration ledger.
11. Report the result to Core through the trusted control channel.
12. Keep the plugin disabled until runtime verification and explicit activation complete.

The ledger lives in the plugin database, not Core's migration table. Migration identifiers are unique and ordered. A checksum mismatch for an already-applied migration is a deployment error; do not silently rerun edited migration code.

DDL transaction support differs by database engine. Do not promise automatic rollback for migrations that perform non-transactional DDL or external side effects. Require forward-fix migrations for those cases and document database-specific rollback guarantees. A rollback operation must itself run in the isolated migration runner against the same plugin database.

Never automatically drop plugin tables or databases on migration failure, disable, package removal, or uninstall.

## Credential rotation and database changes

Store a monotonically increasing `credential_version` in Core's database registry. Every database configuration or credential change increments it atomically and clears `verified_at`. The connection payload is encrypted at rest with Laravel's application encrypter; the Core admin UI exposes only whether a database is configured and never returns the stored payload or password. Preserve the old application encryption key through Laravel's supported previous-key rotation mechanism when rotating `APP_KEY`; otherwise existing encrypted plugin configurations become unreadable and must be re-entered. Never solve key rotation by exporting the Core application key to a plugin or supervisor. Runtime verification must bind to that exact version. Provision new credentials through the protected secret channel, verify them from the isolated runtime, and only then retire old credentials. Any credential change invalidates runtime verification and removes the plugin from routing until reverified.

A database endpoint change is a migration/redeployment event, not a simple configuration edit. Keep the previous database intact until an explicit, verified data migration and cutover have completed.

## Disable, uninstall, and recovery

Disable sequence:

1. Persist a deny-routing state.
2. Remove the plugin from gateway discovery and invalidate active runtime verification.
3. Confirm that new requests can no longer be routed.
4. Stop the isolated process through the supervisor.
5. Retain the package, database, migration ledger, and encrypted database registry unless separately requested.

Uninstall removes staged or installed code only after confirming the runtime is stopped and unroutable. The current Core deletion path invalidates the registry generation and clears runtime identity before deleting code. It preserves plugin data and encrypted database credentials by default; it does not yet confirm an external runtime is stopped because no supervisor is implemented. Data deletion requires a separate administrator action, clear plugin/database identity confirmation, and an auditable irreversible-operation record.

On Core restart, do not infer that a plugin is active from stale process IDs, old health results, or an enabled flag. Reconcile every runtime against its deployment generation and re-verify before routing.

## Required acceptance tests

Before enabling any application plugin, automated tests must prove:

- plugin PHP, providers, routes, commands, views, and migrations are never executed in Core;
- a configured database without a deployed runtime cannot activate or route;
- a running but unverified runtime cannot activate or route;
- a runtime with a mismatched plugin ID, package digest, generation, protocol, or database credential version is rejected;
- expired and replayed verification challenges are rejected;
- a plugin runtime cannot read Core files, Core secrets, another plugin's files, or another plugin's database;
- the migration runner cannot connect to Core or another plugin database;
- migration concurrency is serialized per plugin;
- failed migrations stop the sequence and preserve diagnostic state without deleting plugin data;
- checksum changes to applied migrations are rejected;
- disabling removes routing before process termination and preserves data;
- Core restart never restores routing from stale verification;
- gateway destination selection cannot be influenced by user input or plugin-supplied URLs;
- authenticated requests retain Core-side object-level authorization, while explicitly public routes receive no user identity.

Until these tests and the corresponding production controls exist, the safe behavior is to keep all application plugins disabled.
