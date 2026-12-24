SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-FileContributor: Lican Huang
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

# Plugin package installation and runtime provisioning

## Trust boundary

Core accepts a ZIP only from an authenticated administrator. The upload is a release
package, not executable code and not a running plugin. Core must never include uploaded
plugin PHP in Composer autoloading, load it with `require`, run its migrations, or
extract it below the application web root.

The current package store is:

```text
/var/lib/yvsou/plugin-packages/<plugin-id>/<version>/
```

The upload staging area is a private temporary directory below
`/var/lib/yvsou/plugin-packages/.staging`. Production deployment must provision this
directory outside the web root, owned by the Core upload worker, with restrictive
permissions. The final package tree is made read-only for the application worker.
Package publication uses a same-filesystem rename so incomplete extraction is not
published as an installed version.

## ZIP and manifest requirements

A package ZIP contains exactly one top-level directory and a `plugin.json` at that
directory's root. The manifest must contain:

- `id`: lowercase stable identifier matching `[a-z][a-z0-9_-]{1,63}`
- `version`: non-empty release version matching the package manager's conservative
  version character allowlist
- `name`: non-empty display name, at most 128 bytes

The ZIP validator rejects absolute paths, drive-prefixed paths, dot and parent
segments, duplicate normalized paths, symbolic links and special files, more than
2,000 entries, an expanded archive above 100 MiB, or an individual entry above
20 MiB. Files are streamed into staging rather than extracted with ZipArchive's
bulk extraction routine. Plugin code is not executed during validation or extraction.

## Runtime provisioning is a separate privileged operation

After package staging, the host `PluginSupervisorManager` must provision an instance
from the immutable package version. It is responsible for the isolated runtime,
DynamicUser/container identity, instance-owned writable data directory, database
provisioning, per-instance mTLS identity, health checks, restart/stop/removal, and
publication of a fresh, validated in-memory supervisor registry snapshot.

Core does not have permission to create system users, containers, systemd units,
certificates, or runtime processes. Do not implement these operations in the Laravel
request process. The privileged supervisor control channel and its authenticated
request/response protocol are a separate required integration; until the production
backend is wired to that channel and end-to-end checks pass, a successfully uploaded
package remains staged and no instance is considered active.

The current supervisor registry is an in-memory, validated snapshot. It is not a
durable `instances.json` file and must not be treated as persistent state across
supervisor restarts. The Admin page may list only fresh instances reported by the
trusted supervisor; stale or missing observations must fail closed.

## Lifecycle

1. Upload and validate the package.
2. Publish the immutable package version in the package store.
3. Request host-supervisor provisioning through its dedicated control channel.
4. Supervisor creates an isolated instance and unique mTLS identity.
5. Supervisor performs health checks and publishes a fresh registry entry.
6. Core may call only a fresh, healthy, running registry instance.

An uploaded package must never cause Core to trust its own manifest as an instance
registry, endpoint, certificate source, or authorization policy.
