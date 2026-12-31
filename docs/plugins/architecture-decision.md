SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

# Plugin architecture decision

## Decision

Core manages plugin identities, registrations, permissions, and API access. It
does not manage plugin operating-system processes. There is no Core plugin
Supervisor, process manager, process registry, process discovery, process
reconciliation, or local/remote process-control agent requirement.

Every plugin is an independent application. **Local and remote plugins have
the same isolation boundary from Core**: each runs in its own OS process and
application runtime, owns its code, dependencies, configuration, data,
frontend, and REST API, and never loads or executes plugin PHP inside Core.
"Local" describes only deployment location, not an in-process extension.

Plugins start, stop, restart, monitor, and recover their own processes using
their own deployment environment. Core does not send process-control commands
and does not infer process state from registration or API availability.

## Core responsibilities

Core owns:
- the durable plugin identity and approval registry;
- public-key proof-of-possession registration and signed receipts;
- administrator approval, temporary disable, and permanent revocation;
- approved permission scopes and their enforcement;
- signed request verification, replay protection, and short-lived credentials;
- fixed, explicitly scoped REST integration operations;
- outbound HTTPS calls to configured plugin endpoints where integration needs them.

The registry records identity and authorization, not process state. Core does
not need a plugin package directory, installation slot, source code, vendor
dependencies, or plugin process handle to register or authorize a plugin.
Package deployment is independently managed by the plugin owner.

## Local and remote deployment

Local and remote plugins use the same registration, authentication,
authorization, REST integration, and revocation contracts. Both communicate
with Core through authenticated HTTPS. Neither receives direct access to
Core's PHP runtime, memory, database connection, filesystem, or secrets.

The deployment location is metadata, not an authentication factor. IP
addresses are observed connection metadata and never establish identity.
Core does not require a remote deployment agent or a local process backend.

## Enable, disable, and revoke

- **Approve Registration** accepts a pending identity and selected requested
  scopes, completing registration in the registered-but-disabled state.
- **Enable Plugin** separately activates Core API access for the approved scopes.
- **Disable Plugin** suspends authorization immediately but preserves identity
  and grants so an administrator can enable it again later.
- **Revoke** permanently invalidates that identity and its grants. Returning
  requires a new identity and registration.
- Disable and revoke do not stop, signal, restart, or otherwise control the
  independent plugin process. API guards reject its protected requests.

Authorization checks must fail closed. Protected requests must consult the
current registration state and enforce the exact granted scope. Do not rely
only on a long-lived cached approval decision. Existing short-lived tokens
must also be rejected after disable or revocation by checking current
identity status at the authorization boundary.

## Security boundaries

All remote plugin endpoints must use HTTPS and their exact host must be
listed in REMOTE_API_ALLOWED_HOSTS. Redirects are disabled and TLS
verification remains enabled. Only fixed REST paths are called. Remote
failures cannot crash Core rendering: shortcode output degrades to a safe
placeholder and filters preserve their input.

ZIP scanning validates archive paths and expansion limits, reads files
without extraction, and reports heuristic findings only. It never installs
or executes source code. Core package inspection must not become a plugin
execution or process-management mechanism.

## Activation gate

Keep plugin activation disabled until plugin-facing Core API routes are
explicitly mapped to signed request/bearer authentication and per-route scope
guards, disable/revocation take effect immediately, and adversarial
end-to-end authorization tests pass.
