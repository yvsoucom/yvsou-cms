SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-FileContributor: Lican Huang
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

# Plugin package installation

## Trust boundary

Core accepts a ZIP only from an authenticated administrator. The upload is a
release package, not executable code and not a running plugin. Core must never
include uploaded plugin PHP in Composer autoloading, load it with `require`,
run its migrations, or extract it below the application web root.

The package store is
`/var/lib/yvsou/plugin-packages/<plugin-id>/<version>/`. Production must
provision it outside the web root with restrictive permissions. Publication
uses a same-filesystem rename so incomplete extraction is not published.

## ZIP and manifest requirements

A package ZIP contains one top-level directory and a `plugin.json` at its
root. The manifest contains a lowercase stable `id`, a conservative
non-empty `version`, and a non-empty display `name`.

The ZIP validator rejects absolute paths, drive-prefixed paths, dot/parent
segments, duplicate normalized paths, symbolic links and special files,
excessive entry counts, expanded size, or individual entry size. Plugin code
is not executed during validation or extraction.

## Independent deployment

After package staging, deploy the package as an independent application using
the hosting environment's process manager or container platform. Core does
not create system users, containers, systemd units, or runtime processes.
Same-server and remote deployments register a REST endpoint in Core and use
the same API contract.

## Registration and activation

Registering an instance creates an immutable instance ID and a unique bearer
credential. The credential is encrypted at rest in Core and its hash is used
for inbound plugin authentication. The new instance starts disabled. The
runtime must receive its secret through a protected deployment channel, pass
the authenticated REST health check, and then be explicitly enabled before
Core routes traffic.

Core health checks are observational only. They never start, stop, or restart
the plugin. An unhealthy or stale instance is automatically excluded from
routing; its own deployment environment is responsible for recovery.
