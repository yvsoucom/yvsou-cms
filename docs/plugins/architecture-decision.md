SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

# Plugin architecture decision

## Decision

The plugin platform is REST-only. There is no Go component and no Core-owned
process Supervisor.

Every plugin is an independent application with its own runtime, deployment,
configuration, data store, and REST API. It may run on the same physical
server as Core or on a remote server. Both deployment modes use the same API
contract and authentication model.

## Core responsibilities

Core is the central credential and health-status manager. It:

- registers plugin instances and their REST base URLs;
- issues, stores, rotates, and revokes per-instance bearer credentials;
- authenticates plugin instances where they call Core;
- calls plugin REST APIs with the appropriate instance credential;
- forwards the user's bearer identity/context when a user invokes plugin
  functionality, without replacing the user token with the instance secret;
- calls each plugin's health endpoint and records last check, latency, and
  health state;
- exposes plugin registration, credential lifecycle, and health status to
  Core administration.

Core does not start, stop, restart, monitor, or reconcile operating-system
processes. It does not execute plugin code in the Core PHP process and does
not share PHP classes or databases with a plugin.

## Plugin responsibilities

Each plugin:

- runs as an independent application/process;
- exposes versioned REST endpoints and a health endpoint;
- validates Core's per-instance bearer credential on Core-to-plugin calls;
- validates user authentication and authorization context for user-scoped
  operations;
- calls Core REST APIs with the user's bearer token when acting on behalf of
  that user, subject to Core authorization;
- owns its own runtime recovery, deployment, logs, dependencies, and data.

A plugin's process manager or hosting platform is outside Core and is selected
by the deployment environment. Core observes health through REST only.

## Same-server and remote deployment

The API contract is identical in both cases:

- same server: use a loopback/private network URL; do not use PHP in-process
  calls or shared application internals;
- remote server: use HTTPS with normal certificate-chain and hostname
  verification;
- never expose instance credentials in URLs, query strings, browser code,
  logs, or error responses;
- credentials are sent in the Authorization bearer header;
- use HTTPS for all non-loopback traffic.

## Credential separation

Two credentials have different purposes and must never be conflated:

1. Instance bearer credential: identifies and authenticates one registered
   plugin instance to Core. Core securely retains the credential material
   needed for outbound REST calls and verifies inbound plugin authentication.
2. User bearer token: represents the actual user and permissions. It is
   propagated for user-scoped Core/plugin operations and is subject to normal
   user authorization and expiry.

Do not forward the Core-to-plugin instance credential as a user's identity.
Do not replace the user's token with an instance credential on plugin-to-Core
calls.

## Activation gate

Plugin activation remains disabled until the PHP implementation passes tests
for secure credential storage, issuance, outbound delivery, rotation,
revocation, inbound plugin authentication, both REST communication
directions, health-check freshness/timeouts, and failure handling.

## Repository cleanup status

The Go Supervisor source tree, Go module, Go-only CI workflow, and
Go-Supervisor protocol/registry documents were removed from `dev-4`.

The next implementation step is to remove the remaining PHP dependency on
the old local Supervisor IPC class and replace it with Core-owned plugin
instance registry, credential, REST gateway, and health-status services.
No Go code or Go build step should be reintroduced.
