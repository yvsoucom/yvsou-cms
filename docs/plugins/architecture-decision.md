SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

# Plugin architecture decision

## Decision

Core owns one logical plugin Supervisor implemented as part of its PHP
application and lifecycle layer. It is not a separate Go service, separately
deployed daemon, or second application. The Supervisor coordinates plugin
processes through small platform-specific process backends.

Plugins remain independent applications: each owns its runtime code,
dependencies, configuration, data, frontend, and REST API. Core does not load
plugin PHP into the Core process.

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

Remote plugin deployments may continue to use static HTTPS endpoint
configuration. Core must not pretend to supervise a remote process it cannot
control. Local process lifecycle management and remote REST integration are
separate deployment modes.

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
`public-key-authentication.md`. HTTPS is required; mTLS is not required.
Ed25519 signing keys prove possession. Optional X25519 keys are separate and
used only for encryption. Short-lived bearer credentials are bound to an
instance and key generation. IP addresses are untrusted connection metadata,
not authentication.

## Security boundaries

All remote plugin endpoints must use HTTPS and their exact host must be
listed in `REMOTE_API_ALLOWED_HOSTS`. Redirects are disabled and TLS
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
