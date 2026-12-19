<!--
SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
-->

# Plugin runtime deployment architecture

## Decision

YVSOU-CMS Core remains installable on ordinary PHP hosting. A plugin backend that contains executable PHP is supported only when the host provides a separately managed execution boundary. Core's browser installer does not silently install a container daemon, create operating-system users, modify systemd, or grant the web process host-administration privileges.

The current supported installation modes — `web`, `headless`, and `both` — select frontend/API behavior. They do not imply that a plugin runtime supervisor or container runtime exists.

## Deployment profiles

| Host profile | Core installation | Application-plugin backend |
|---|---|---|
| Shared PHP hosting | Supported | Unavailable; keep plugins disabled |
| Single VPS with PHP-FPM, no supervisor/container runtime | Supported | Unavailable; keep plugins disabled |
| Managed Linux host with an independently administered runtime supervisor | Supported | Eligible only after the supervisor, gateway, and isolation acceptance tests are deployed |
| Container platform with a dedicated per-plugin isolation policy | Supported | Eligible only after runtime identity, secret delivery, network, filesystem, and migration boundaries are verified |

A separately hosted Vue frontend does not provide plugin backend isolation. A separate PHP-FPM pool alone is not sufficient if it can read Core files, environment variables, application keys, database credentials, or other plugin data.

## Control plane and data plane

- Core is the control plane. It stores package metadata, desired lifecycle state, encrypted database configuration, credential versions, and verified runtime identity.
- A separately installed supervisor is the privileged host component. It is not shipped as an executable plugin and is never invoked through arbitrary plugin-supplied shell commands.
- Each plugin runtime is a data-plane workload with a distinct OS/container identity, read-only package mount, plugin-owned writable data, and only its own database secret.
- Core's gateway routes only to a destination registered by the trusted supervisor after identity verification. It never accepts a plugin URL from a browser or plugin manifest.

The supervisor must expose a private authenticated control interface to Core. The interface must support idempotent provision, inspect, stop, and remove operations, generation-bound challenges, health reporting, and credential-version acknowledgement. Its transport authentication and authorization are independent of public user bearer tokens.

## SQLite ownership

Set `PLUGIN_RUNTIME_SQLITE_ROOT` to an absolute, pre-provisioned directory outside the Core application tree (for example, `/var/lib/yvsou-plugin-runtime/databases`). The directory and its parent ownership are managed by the host administrator, not the Core web process. The supervisor creates one direct child directory per plugin and assigns that directory and its SQLite database to that plugin's isolated OS identity. SQLite WAL/SHM sidecar files are created beside the database, so the plugin identity must have the required write access to its own directory. Other plugin identities and the Core PHP identity must not have access to that directory. Core only validates the configured root and any existing plugin path, then stores the path as encrypted configuration; it does not create directories or files, chmod/chown them, open the database, or run migrations. Do not point this setting at `storage/`, the application tree, a shared writable directory, or a path reachable through a symlink. If the runtime-owned root is missing or unsafe, SQLite configuration fails closed. If the host cannot provide this ownership boundary, SQLite-backed plugin activation is unavailable. MySQL/MariaDB credentials are likewise delivered only to the matching isolated runtime.

## Installation behavior

The Core installer does not require Docker, Podman, systemd, root access, or a host control socket. The optional runtime supervisor is a separate host-administration deployment step and must be explicitly registered and verified. Missing supervisor capability is a normal unsupported-host condition, not an installation failure.

Until the supervisor, trusted gateway, secret broker, and isolated migration runner are implemented and installed, Core must:
- allow plugin package inspection and safe removal;
- allow encrypted database configuration to be saved without connecting to it;
- show legacy activation markers as inactive and allow administrators to clear them;
- reject every new activation request;
- never execute plugin PHP, routes, views, commands, or migrations in Core.

## Implementation order

1. Define and version the private supervisor control protocol and its authentication.
2. Implement the host supervisor with per-plugin OS/container identities and restrictive mounts.
3. Implement secret delivery and runtime-owned SQLite provisioning.
4. Implement the isolated migration runner and plugin-owned migration ledger.
5. Implement the Core runtime registry and challenge verification.
6. Implement the Core gateway with trusted destination resolution and Core-side authorization.
7. Enable activation only after the complete acceptance suite passes on every supported deployment profile.

Do not enable plugins by adding a filesystem flag or by manually editing the Core registry.
