# Host Plugin Supervisor control protocol

## Status and implementation boundary

This contract defines the privileged control boundary between Laravel Core and the
host-level Plugin Supervisor. It is not an implementation and does not make plugin
activation available. The supervisor must be a separate Linux service and must never
run inside a Laravel worker, queue worker, PHP-FPM process, or plugin workload.

The first host implementation is planned as a small Go service using the standard
library and Linux Unix-domain socket peer credentials. Go is selected for a
self-contained static deployment artifact, straightforward systemd integration, and
a small dependency surface. The service must not use a shell or accept executable
commands from Core.

## Control socket

- Path: `/run/yvsou/plugin-supervisor/control.sock`.
- Parent directory: root-owned, mode `0750`; socket mode `0660`.
- The socket group is a dedicated group shared only with the Core service identity.
- The supervisor verifies Linux `SO_PEERCRED` on every accepted connection and
  permits only the configured Core UID/GID. A filesystem mode check alone is not
  authentication.
- Plugin workloads, web-server users, queue workers with different identities,
  and ordinary administrators have no direct socket access.
- Use one bounded request and one bounded response per connection. Maximum request
  and response size: 64 KiB. Apply a short read/write deadline and reject trailing
  JSON values, unknown fields, invalid UTF-8, and malformed requests.
- Requests and responses are JSON objects, not shell fragments or command lines.
  Each request carries a random request ID and an idempotency key. The supervisor
  records an audit event for every accepted or rejected lifecycle operation.

## Request envelope

Every request has this shape:

```json
{
  "protocol_version": 1,
  "request_id": "random-correlation-id",
  "idempotency_key": "random-operation-id",
  "operation": "status",
  "instance_id": "instance-edu-0001"
}
```

Only the following operations are in the initial allowlist:

- `status`: read lifecycle state for one known instance.
- `list`: return bounded metadata for known instances.
- `provision`: create a pending instance from an already-staged plugin ID and
  version. The caller cannot supply a filesystem path, executable, arguments,
  environment variables, systemd unit text, database DSN, certificate SAN, or
  network endpoint.
- `start`: start a known provisioned instance.
- `stop`: stop a known instance and remove it from routable state immediately.
- `remove`: retire a stopped instance, revoke its identities, and remove runtime
  state. Package releases are immutable shared artifacts and are not deleted by
  instance removal.
- `rotate_identity`: request controlled certificate/key rotation for a known
  instance. The issuer derives the permitted identity from the supervisor's
  authoritative instance record; the caller cannot choose SANs or key paths.

No generic `exec`, `run`, `systemd_unit`, `container_args`, `write_file`, or
arbitrary path operation is permitted. A request may reference only validated
plugin IDs, conservative version strings, and immutable supervisor-issued instance
IDs.

## Response envelope

Responses contain `protocol_version`, `request_id`, `status` (`ok` or
`error`), a stable machine-readable `code`, and bounded `data` or `message`.
Never return private keys, database credentials, bearer tokens, secret material,
full environment variables, or arbitrary host file contents. Error messages must
not include secrets or sensitive filesystem details.

## Provisioning transaction

The supervisor owns the authoritative lifecycle state machine:

`staged -> pending -> provisioning -> starting -> healthy -> running`

Failure transitions go to `failed`; retirement transitions go through
`stopping -> stopped -> revoking -> removed`. Only `running` plus a fresh
health check and successful bidirectional mTLS verification may be published as
routable.

Provisioning must:

1. Resolve the package ID/version under the fixed package root using directory
   file descriptors and no-follow semantics; reject symlinks and path escapes.
2. Verify the package manifest matches the requested ID/version and verify a
   trusted package signature before executing any package code. Until signature
   verification is implemented, provisioning must remain disabled.
3. Allocate a new immutable random instance ID and reserve it transactionally.
4. Create an instance-owned writable data directory separate from the read-only
   package release.
5. Create a dedicated plugin database and scoped credentials through a secret
   delivery mechanism. Credentials must not appear in Core responses, logs,
   command arguments, or the registry.
6. Create an isolated systemd unit using `DynamicUser=yes`, `NoNewPrivileges=yes`,
   `PrivateTmp=yes`, `ProtectSystem=strict`, `ProtectHome=yes`, restrictive
   `ReadWritePaths`, `RestrictAddressFamilies`, `SystemCallFilter`, resource
   limits, and an explicit network policy. The exact writable paths and network
   destinations must be derived from trusted supervisor policy, never package
   metadata.
7. Obtain a unique per-instance identity. The private key is generated inside the
   instance's protected credential boundary; the issuer validates a CSR against
   the supervisor's pending instance record and signs only the expected URI SAN.
8. Start the unit, verify process identity and health, then verify mTLS in both
   directions and delegation audience binding.
9. Atomically publish the instance in the runtime registry only after all checks
   pass. On any failure, stop the workload, revoke issued credentials, remove
   partial routing state, and preserve audit metadata.

## Registry and routing

The supervisor is the sole writer of
`/run/yvsou/plugin-supervisor/instances.json`. Publish through a temporary file in
the same directory, fsync the file, atomically rename it, and fsync the directory.
Core reads the registry but cannot modify it.

The first release supports one running instance per plugin slug. If multiple
instances are present without an explicit pool policy that binds delegation
audiences and identities, Core must fail closed rather than select an arbitrary
instance. Pool routing is a separate feature requiring an explicit policy,
health-aware selection, and audience authorization.

## systemd and service lifecycle

The supervisor itself runs as a dedicated privileged service with a narrowly
scoped policy. It may manage only units with a fixed prefix and fixed generated
unit templates. It must not permit caller-controlled unit names or unit contents.
Plugin units use `DynamicUser=yes`; do not create persistent per-plugin Unix users
or groups. The supervisor's own privileged operations must be isolated behind
small functions with validated typed inputs.

Stopping or removing an instance first removes it from routing, then stops its
unit, revokes its certificates and outstanding delegation audiences, securely
destroys instance secret material, and finally removes instance-owned writable
data according to retention policy. Shared immutable package releases are retained.

## Activation gate

EduPlugin and MoneyPlugin remain inactive until all of the following exist and
have integration tests:

- authenticated control socket with peer credential checks;
- signed package verification and immutable package resolution;
- systemd `DynamicUser` sandbox and resource/network restrictions;
- per-instance database and secret delivery;
- unique instance mTLS identity issuance, rotation, and revocation;
- verified mTLS in both Core-to-plugin and plugin-to-Core directions;
- delegation token audience bound to the exact authorized instance or explicit pool;
- health checks and atomic registry publication;
- rollback tests for every partial provisioning failure.

A staged ZIP is not an installed runtime, and a running process is not a trusted
plugin until every activation gate succeeds.
