<!--
SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
-->

# Plugin instance management and runtime selection

## Decision

A YVSOU installation has exactly one Core instance. It may manage multiple independently deployed plugin instances. Each installed plugin has one desired instance by default; horizontal replicas are a later scaling feature, not part of initial lifecycle management.

A plugin instance may run:
- on the Core host using the lightweight Linux process driver;
- on the Core host using rootless Podman;
- on the Core host using Docker;
- on a separately administered plugin host using one of the same approved drivers.

The physical location and runtime driver are deployment properties. They do not change the plugin REST API contract. Plugin-to-Core and Core-to-plugin application communication remains versioned REST over authenticated HTTPS (or a private local HTTPS endpoint). No direct Core database access, PHP inclusion, shared filesystem, or browser-to-plugin URL is permitted.

## Runtime driver identifiers

Persist only these administrator-selected identifiers:
- `process`: a dedicated systemd service unit per plugin using `DynamicUser=yes`, systemd-managed persistent/runtime directories, filesystem restrictions, seccomp/AppArmor where available, cgroup CPU/memory/process limits, and explicit network policy.
- `podman`: administrator-managed Podman using approved OCI images and fixed launch policy. Prefer rootless Podman with verified user-namespace mappings.
- `docker`: administrator-managed Docker Engine using approved OCI images and fixed launch policy. Prefer rootless Docker with verified user-namespace mappings.

`DynamicUser=yes` applies to the systemd Process Driver only. It is not a shared identity switch for Podman or Docker. Container engines manage container identities through their own user, user-namespace, and daemon/rootless mechanisms. The supervisor must validate each driver's effective identity and isolation independently.

The selected driver is a requested policy, not evidence that the driver exists or is safe. The trusted supervisor reports installed capabilities. Core must display unavailable/incompatible when the selected driver is not installed or fails the security capability checks. Core must not install container engines, create OS users, modify systemd, or grant its web worker host-administration privileges.

## Core plugin manager experience

For each application plugin, the manager should display separate fields:
- package state and immutable package digest;
- dedicated database configuration state and credential version;
- target host (local supervisor or a registered remote node);
- requested runtime driver;
- runtime instance state (absent, provisioning, starting, healthy, unhealthy, stopping, stopped, failed);
- deployment generation and last verified health time;
- activation state (disabled or active).

The manager actions are distinct:
1. Save runtime target and driver preference. This does not create or start a process.
2. Create/redeploy instance. This sends a fixed, authenticated supervisor provision operation for the current package digest and generation.
3. Inspect/refresh status. The response is accepted only after supervisor identity and signed protocol validation.
4. Stop instance. Core first denies routing, then asks the supervisor to stop it.
5. Remove instance code. Core first denies routing and confirms stop; plugin database configuration and plugin-owned data remain preserved.
6. Activate. Allowed only after package, database, runtime identity, protocol, challenge, health, migration, and authorization checks have all passed.

Never use a single enabled flag to represent package installation, runtime creation, or activation.

## Remote plugin host registration

A remote host is a separately administered supervisor node, not an arbitrary URL field on a plugin manifest. Registration must bind:
- a random immutable node ID;
- a pinned supervisor signing public key and key version provisioned out of band;
- a mutually authenticated transport identity (mTLS certificate or equivalent);
- the supported supervisor protocol version;
- the allowed runtime drivers and security capabilities;
- an administrator-approved set of plugin IDs this node may host;
- a revocation status and last successful authenticated heartbeat.

Core must never accept a signing key supplied by the remote node itself. A browser cannot register a node or set its endpoint. Endpoint changes require an administrator action and re-verification. Remote requests must defend against SSRF, DNS rebinding, redirects, private-address bypasses, and credential forwarding. Prefer a node-initiated outbound control channel or a pinned mTLS endpoint with strict destination policy.

One plugin's instance is bound to one node ID, plugin ID, and deployment generation. A node cannot claim or serve another Core installation. This project supports one Core installation per deployment; no multi-Core tenancy or shared plugin instance is introduced.

## Provisioning lifecycle

1. Admin selects a registered node and an allowed runtime driver.
2. Core validates the package manifest, package digest, plugin contract version, and current deployment generation.
3. Core confirms the dedicated plugin database is configured and its credential version is current.
4. Core sends a fixed `provision` operation to the trusted supervisor. It does not send shell commands, arbitrary image names, arbitrary URLs, or plaintext credentials.
5. Supervisor chooses an administrator-approved runtime profile and immutable image/executable. For the Process Driver, it creates a fixed systemd unit with `DynamicUser=yes`; systemd allocates the transient UID/GID. For Podman/Docker, it applies the engine's own user-namespace and container identity controls, preferring rootless operation. The supervisor verifies effective filesystem, network, process, syscall, and resource restrictions, then provisions only that plugin's database access.
6. Supervisor starts the disabled instance and returns a signed, correlated response containing instance identity, node identity, generation, package digest, driver, protocol version, and private service endpoint identifier.
7. Core verifies the signature against the already-pinned node key, response correlation, generation, digest, identity, and protocol. The endpoint is stored only in the trusted runtime registry.
8. The isolated migration runner verifies the plugin database and applies plugin-owned migrations.
9. Core issues and consumes the existing one-time verification challenge only through the trusted control channel.
10. Health and protocol checks pass. The plugin remains disabled until an administrator explicitly activates it.

Any timeout or ambiguous result is reconciled with an authenticated inspect operation. Core must not create a second instance merely because a provision request timed out. Idempotency keys are mandatory for state-changing operations.

## REST gateway

The gateway resolves a private destination only from the verified runtime registry. It never trusts:
- plugin manifest URLs;
- request parameters or headers containing a host/port;
- a URL returned by an unauthenticated health endpoint;
- browser-supplied plugin routes.

Core authenticates the current user and performs its normal permission and object-level checks before forwarding an explicitly allowlisted request. The plugin receives only the minimum user context required by the versioned contract. Core does not blindly forward cookies, session identifiers, arbitrary authorization headers, or its own internal credentials.

Plugin responses are bounded by request timeout, response-size, content-type, and header policies. Rate limits and circuit breakers prevent an unhealthy plugin from exhausting Core workers. Plugin failure must not make Core unavailable.

## Resource policy

The process driver must use a dedicated system service unit with `DynamicUser=yes`, and apply memory, CPU, process-count, file-descriptor, disk, request, and timeout limits through OS facilities. Use `StateDirectory=` for persistent plugin state and `RuntimeDirectory=` for disposable runtime files; do not leave persistent files in arbitrary paths owned only by a recyclable UID. Keep plugin code read-only. The fixed unit must also apply filesystem, device, kernel, process-visibility, syscall, and network restrictions. The supervisor must verify the effective unit/cgroup properties and reject provisioning if required kernel/systemd controls are unavailable. DynamicUser is an identity-management feature, not a complete sandbox.

Podman and Docker drivers must independently verify per-plugin user-namespace/UID mapping and apply equivalent per-plugin limits, read-only mounts, no privileged mode, no host PID/network namespace, no runtime socket mount, no Core source/secrets mount, and restricted egress. Rootless mode is preferred but does not replace the remaining sandbox controls. No plugin-supplied Dockerfile, OCI image, entrypoint, or host command is executed without an administrator-approved build and launch policy.

A low-memory Core host may choose a remote node for a plugin. Runtime placement must not require Core itself to install Podman or Docker.

## Current implementation status

The Core currently has:
- a plugin package manager and dedicated database configuration UI;
- a runtime deployment registry and generation invalidation;
- a typed supervisor request boundary and an unavailable-by-default adapter;
- a one-time verification challenge ledger.

The Core does **not** yet have:
- persisted runtime driver or remote-node selection in the plugin manager;
- remote supervisor enrollment and revocation;
- a working local process, Podman, or Docker driver. The planned Process Driver identity model is systemd `DynamicUser=yes`. Podman/Docker use their own container identity and user-namespace mechanisms;
- an authenticated remote supervisor transport;
- a plugin instance provision/inspect/stop implementation;
- the REST gateway, secret broker, or isolated migration runner.

Therefore, the manager must continue to report instance creation as unavailable and keep activation blocked. A runtime selection control must not be presented as a working deployment until it is persisted, validated against a registered supervisor's capabilities, and covered by lifecycle tests.
