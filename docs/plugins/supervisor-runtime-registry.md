# Plugin Supervisor runtime registry

The active runtime registry is an in-memory snapshot owned by the Linux Go
Supervisor. There is no `instances.json` file, filesystem registry, or
Core-readable credential directory. Core queries the Supervisor over its
authenticated Linux abstract Unix socket.

## Registry contents

The registry contains only allowlisted, non-secret metadata:

- immutable instance ID;
- plugin slug;
- observed lifecycle status;
- authenticated heartbeat timestamp.

It never contains or returns endpoints, certificate paths, private keys, DSNs,
tokens, arbitrary executable paths, or caller-controlled command arguments.
The current read-only control API returns only this metadata.

A complete snapshot is validated before publication and swapped atomically.
Duplicate IDs, invalid slugs/statuses, missing heartbeat timestamps, and
snapshots exceeding 256 instances are rejected without changing the previous
accepted snapshot. A Supervisor restart begins with an empty registry.

## Trust and discovery boundary

The registry is a cache of verified actual runtime state, not desired state.
A database row, uploaded package, unit name, PID, or successful `systemctl`
query alone is not sufficient to make an instance routable.

A future reconciler must observe only Supervisor-owned, fixed-prefix systemd
units and must fail closed unless all of the following are verified:

1. The unit is loaded from the exact approved unit template and is bound to
   Supervisor-created immutable instance metadata.
2. The unit has the required hardening properties, including
   `DynamicUser=yes`, `NoNewPrivileges=yes`, and `ProtectSystem=strict`.
3. The main PID and cgroup reported by systemd agree with the process's
   `/proc` cgroup membership.
4. The executable resolves beneath the immutable, verified release directory;
   symlink and path traversal escapes are rejected.
5. The instance identity is valid, unique, and associated with the exact
   approved release and plugin slug.
6. The instance has completed authenticated health checking and bidirectional
   mTLS verification, and its heartbeat is authenticated and fresh.

A process being alive, a unit being active, or a TCP port accepting connections
must never by itself produce `running`. Until the full identity, health, and
mTLS checks exist, activation remains blocked and no instance is made routable.

## Reconciliation and publication

On startup and after every install, update, remove, restart, or recovery
operation, the Supervisor must perform a complete observation and rebuild the
in-memory snapshot. Periodic reconciliation must also detect unexpected
process exits and stale identities.

- Bound the number of units and output size; use fixed executable paths,
  fixed arguments, strict timeouts, and no shell.
- Treat command failures, malformed output, duplicate identities, unexpected
  units, incomplete observations, and limit violations as a failed
  reconciliation. Never publish a partial snapshot.
- Build and validate the entire candidate snapshot before the atomic registry
  swap.
- On update, verify and stage an immutable release, start it in isolation,
  verify instance identity and authenticated health, publish only after all
  checks pass, then retire the previous release.
- If update or recovery fails, retain or restore the previous healthy release
  and reconcile from actual observed state. Never reconstruct runtime state
  from desired state alone.
- Persist desired versions/configuration and protected identity material
  separately under Supervisor control. Core database values must never become
  root-level commands, arbitrary paths, or executable arguments.

## Current implementation status

Implemented: in-memory registry, atomic snapshot replacement, strict metadata
validation, authenticated read-only IPC, bounded request/response framing,
peer credential checks, and stale-heartbeat handling.

Not yet implemented: systemd process discovery, PID/cgroup/executable
verification, lifecycle operations, signed package verification, durable
desired-state reconciliation, health probes, authenticated heartbeat
verification, mTLS issuance/rotation/revocation, and secure mTLS configuration
delivery to Core.

Consequently, the current registry starts empty and remains empty until a
trusted reconciler can supply fully verified observations. Core's plugin
gateway intentionally fails closed. Do not enable EduPlugin or MoneyPlugin
runtime activation yet.
