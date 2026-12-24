SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

# Plugin architecture decision

## Decision

The plugin platform is REST-only. There is no Go component and no Core-owned
process Supervisor. Every plugin is an independent application with its own
runtime, deployment, configuration, data store, and REST API. It may run on
the same physical server as Core or on a remote server.

## Core responsibilities

Core is the plugin instance registry, credential manager, REST gateway, and
health-status manager. It:

- registers plugin instances and their REST base URLs;
- issues, encrypts, rotates, and revokes per-instance bearer credentials;
- authenticates plugin instances calling Core;
- calls plugin REST APIs with the instance credential and, separately, the
  user's delegated bearer context;
- calls each plugin's health endpoint and records health, latency, and the
  last successful check;
- routes traffic only to an explicitly enabled instance with fresh healthy
  status.

Core does not start, stop, restart, monitor, or reconcile operating-system
processes. It does not execute plugin code in the Core PHP process and does
not share PHP classes or databases with a plugin.

## Plugin responsibilities

Each plugin runs as an independent application, exposes versioned REST and
health endpoints, authenticates Core's instance credential, validates user
delegation, and owns its deployment, process recovery, logs, dependencies,
and data. Its process manager or hosting platform is outside Core.

## Same-server and remote deployment

Both deployment modes use the same REST contract:

- same server: loopback HTTP or HTTPS; never use PHP in-process calls;
- remote server: HTTPS with standard server certificate and hostname
  verification;
- never expose credentials in URLs, browser code, logs, or error responses.

## Credential separation

1. Instance bearer credential identifies one registered plugin instance.
   Core stores an encrypted copy for outbound calls and a SHA-256 hash for
   inbound verification.
2. User bearer token represents the actual user and permissions. It is
   propagated for user-scoped operations and remains distinct from the
   instance credential.
3. Admin bearer token authorizes administrative registration, configuration,
   rotation, revocation, and enablement operations.

Never substitute one credential for another.

## Current implementation

The PHP database-backed registry, encrypted credential storage, hash-based
inbound authentication, rotation/revocation, REST gateway, and scheduled
health checker are implemented on dev-4. New instances default to disabled;
routing requires explicit enablement and a recent successful health check.

The obsolete Go Supervisor, PHP process backends, and local IPC manager have
been removed.

Still required before production activation:

- administrator registration and secure one-time credential delivery;
- plugin runtime installation of the issued credential;
- /api/v1/health endpoints in each plugin application;
- end-to-end tests for both REST directions, rotation, revocation, and
  disabled-instance rejection.

Do not enable plugin activation until these items pass.
