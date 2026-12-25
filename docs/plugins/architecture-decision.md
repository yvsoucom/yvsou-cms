SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

# Plugin architecture decision

## Decision

Core owns one logical plugin Supervisor implemented as part of its PHP
application and lifecycle layer. It is not a separate Go service, separately
deployed daemon, or second application. The Supervisor coordinates plugin
processes through small platform-specific process backends.

Plugins are independent applications. **Local and remote plugins have the
same isolation boundary from Core**: each runs in its own OS process and
application runtime, owns its code, dependencies, configuration, data,
frontend, and REST API, and never loads or executes plugin PHP inside Core.
A local plugin is not an in-process extension; local describes only where
its independent process is deployed.

Both deployment types use the same plugin identity, registration,
authentication, authorization, REST integration, lifecycle-state, and
revocation contracts. Neither receives direct access to Core's PHP runtime,
memory, database connection, filesystem, or secrets. Communication with Core
uses the defined authenticated HTTPS interfaces.

## Core responsibilities

Core's plugin lifecycle layer:
- owns the authoritative in-memory runtime instance registry;
- assigns immutable instance IDs and provisions registration challenges;
- starts, stops, and rediscovers locally managed plugin processes through a
  platform process backend;
- reconciles already-running managed processes after Core restarts;
- validates plugin registration and runtime identity;
- exposes only fixed, scoped REST integration operations;
- keeps package inspection separate from installation and execution.

The registry is runtime state, not a second persistent database registry.
Installed package metadata and deployment configuration are durable inputs;
process handles and registration sessions are reconstructed at runtime.
The process backend must verify a discovered process identity before Core
accepts it. A PID or IP address alone is never proof of identity.

Remote plugin processes are first-class deployments, not merely static REST
endpoints. Core's same PHP Supervisor owns their logical instance identity,
desired state, registration, authorization, health, and revocation. It does
not claim direct OS process control on the remote host.

A trusted remote deployment agent or platform adapter is responsible for
starting, stopping, and observing the remote process. It reports lifecycle
events to Core over an authenticated control channel using a separately
provisioned agent identity. Core accepts an event only after verifying the
agent, its allowed deployment scope, immutable instance ID, and a fresh
event sequence/generation. The plugin itself cannot self-assert that it is a
new process generation. Plugin public-key registration remains a separate
proof-of-possession step.

Core can send desired-state commands to that agent (start, stop, restart)
and receive acknowledged outcomes. If no trusted agent is installed, Core
supports remote HTTPS integration and registration but cannot promise remote
process start/stop/restart. A remote endpoint's availability is not proof
that its process is managed by Core.

The local process backend and remote deployment adapter differ only in
deployment-specific process control and process attestation. Both manage
separate plugin processes and feed the same in-memory Supervisor authority;
neither changes the plugin/Core isolation model or plugin-facing API contract.

## Process model and recovery

There is one logical Supervisor authority inside Core. It uses an in-memory
registry and a narrow process-backend contract; it does not require a Go
Supervisor, systemd observer, or separate registry service.

On Core startup, the lifecycle layer asks the configured backend to discover
previously managed processes, verifies each process handle and immutable
instance identity, rebuilds its in-memory view, and issues fresh one-time
registration challenges. A plugin that is still running must re-register
before its API access is restored. A plugin process that has exited is
restarted according to its configured restart policy.

On an individual plugin restart, only that instance receives a new runtime
registration session. Other instances remain registered. Old bearer tokens,
challenges, and nonce windows must not be reused.

The deployment must run a single authoritative lifecycle owner for a given
local process set. Ordinary multi-worker PHP-FPM request workers must not each
create independent competing Supervisor registries. Until a process-safe
ownership mechanism is implemented and tested, lifecycle activation must
fail closed in unsupported multi-owner configurations.

## Authentication

Plugin instance identity is established through the Supervisor-backed
public-key registration protocol documented in
public-key-authentication.md. HTTPS is required; mTLS is not required.
Ed25519 signing keys prove possession. Optional X25519 keys are separate and
used only for encryption. Short-lived bearer credentials are bound to an
instance and key generation. IP addresses are untrusted connection metadata,
not authentication.

## Security boundaries

All remote plugin endpoints must use HTTPS and their exact host must be
listed in REMOTE_API_ALLOWED_HOSTS. Redirects are disabled and TLS
verification remains enabled. Only fixed REST paths are called. Remote
failures cannot crash Core rendering: shortcode output degrades to a safe
placeholder and filters preserve their input.

ZIP scanning validates archive paths and expansion limits, reads files
without extraction, and reports heuristic findings only. It never installs
or executes source code. Package installation and process execution must use
the lifecycle layer and configured process backend, not web-request ZIP
extraction.

## Activation gate

Keep plugin activation disabled until process start/stop/recovery, Supervisor
reconciliation, public-key registration, inbound request authorization,
lifecycle revocation, and adversarial end-to-end tests pass.
