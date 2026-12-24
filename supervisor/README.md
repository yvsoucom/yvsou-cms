SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-FileContributor: Lican Huang
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

# Host Plugin Supervisor (in-memory registry foundation)

This is a separate Linux Go service. It is not loaded by Laravel and does not run
plugin code in the Core process.

## Runtime registry model

The active runtime registry exists only in Supervisor memory. There is no
`instances.json` file and no file-backed active-state source of truth.

- The registry stores only observed, validated runtime metadata: immutable
  instance ID, plugin slug, lifecycle status, and heartbeat timestamp.
- A complete snapshot is validated before publication and swapped atomically.
  Readers see either the previous complete snapshot or the new complete snapshot.
- Invalid snapshots (including duplicate IDs) are rejected without disturbing
  the last accepted snapshot.
- Each successful rebuild increments an in-memory generation number.
- A Supervisor process restart starts with an empty registry. It must not infer
  that a plugin is running merely because an installation or desired-state record
  exists.

## Plugin update and recovery contract

When the lifecycle/reconciliation engine is implemented, every install, update,
remove, restart, or recovery operation must trigger a fresh observed-state
reconciliation and rebuild the in-memory registry. For an update, the required
sequence is:

1. Verify and stage the immutable new release.
2. Start the new release under its isolated systemd identity and configuration.
3. Verify its per-instance identity and perform authenticated health checks.
4. Only after verification, atomically publish the new observed snapshot.
5. Retire the previous release after the replacement is healthy; if startup or
   health checks fail, keep or restore the previous healthy release and rebuild
   the registry from the actual resulting process state.

The in-memory registry is a cache of verified actual runtime state, not desired
state. Desired plugin versions/configuration and protected identity material need
separate trusted persistence. Supervisor must never treat arbitrary Core database
values as root-level commands, paths, or executable arguments.

A reusable TLS 1.3 mTLS identity verifier now exists as a separate component.
It validates the peer chain against explicit trust roots, enforces client/server
extended key usage, and requires the exact expected SPIFFE URI SAN selected
from trusted instance state; expected identities must use the canonical
`spiffe://` form without user info, ports, query strings, or fragments.

An initial certificate lifecycle primitive now supports CA-signed, per-instance
leaf issuance, renewal with a new key and serial, and serial revocation checks
during peer verification. Plugin certificates are short-lived and carry both
client-auth and server-auth EKUs for bidirectional mTLS. Instance IDs and plugin
slugs are validated before being embedded in the SPIFFE URI.

A durable issuer-store primitive now creates or reloads a trust-domain-bound
ECDSA CA identity. The private key is PKCS#8 PEM in a service-owned directory
with mode 0700 and a key file with mode 0600; the certificate is also mode 0600.
The loader rejects symlinks, non-regular files, unexpected ownership, broad
permissions, partial certificate/key pairs, mismatched keys, invalid CA usage,
and trust-domain mismatches. Creation is exclusive and files are synced before
returning. Production must use a root-owned directory (expected UID 0), such as
`/var/lib/yvsou-plugin-supervisor/pki`.

A bounded issuer-rotation primitive now supports switching the active
signing CA while retaining the previous CA in the returned trust-root pool for
an explicit overlap period (maximum 30 days). It can also serialize the active
and still-valid previous public certificates as a PEM trust bundle; the old
root is omitted after the overlap deadline. This is only a serialization
primitive, not a distribution channel. The caller must deliver the expanded
bundle over an authenticated channel before issuing identities from the
replacement CA; otherwise peers that have not received the new root will reject
those identities.

A durable issuer-rotation snapshot primitive now persists the active CA
certificate and PKCS#8 signing key together with the previous public trust
anchor and overlap deadline in one mode-0600, service-owned file. Writes use a
private temporary file, file sync, atomic rename, and parent-directory sync.
Loading strictly validates the version, trust domain, CA constraints, key match,
serial/key separation, overlap bounds, file ownership, and permissions. Expired
previous anchors are discarded on save/load. The store now exposes a persist-before-publish rotation transaction: it validates a replacement issuer, writes the complete active/previous snapshot atomically, and only then changes the in-memory active issuer. A failed write leaves the old issuer active. It rejects another rotation while the previous issuer's overlap is still live, avoiding premature removal of an advertised trust anchor. Supervisor startup now restores this committed snapshot before opening the control socket when mTLS PKI flags are supplied. If no rotation snapshot exists, it loads or creates the initial issuer identity and commits the first snapshot before continuing. An existing corrupt, inaccessible, or trust-domain-mismatched snapshot aborts startup; it is never silently replaced. The durable revocation denylist is loaded from the same protected directory and also aborts startup on invalid state. This is startup recovery only: certificate issuance, authenticated trust-bundle delivery, and peer-verification integration remain disabled.

A durable revocation-store primitive now persists revoked certificate serials
in a bounded, canonical text format. It validates serial encoding, ordering,
timestamps, file ownership and mode; reads through a no-follow file descriptor;
and writes a replacement snapshot using a private temporary file, file sync,
atomic rename, and directory sync. A corrupt or inaccessible store is a startup
error, never an empty denylist. Revocation decisions are added to the in-memory
denylist before persistence is attempted, so a persistence failure still denies
the serial in the current process and must be treated as a control-plane failure.

**Important limitations:** issuer storage is protected filesystem storage, not
an HSM, TPM, encrypted keystore, or protection against host/root compromise.
The issuer store and rotation set are not wired into process startup, issuance,
or peer verification. Rotation state and trust-bundle distribution are
in-memory only; a restart loses the overlap state. Leaf identity records and
issued private keys remain in memory. The durable revocation store is currently
a standalone primitive and is not yet wired into certificate renewal, revocation,
or peer verification. Durable rotation transactions, trust-bundle distribution,
renewal scheduling, secure private-key delivery, and authenticated health-check
wiring remain outstanding. None of these primitives makes instances routable
or eligible for activation.

A minimal read-only systemd status adapter now exists as a separate component.
It queries one Supervisor-derived unit name using the fixed `/usr/bin/systemctl`
executable, fixed `show` properties, a short timeout, and bounded output. It
returns only basic unit state. It does not infer instance identity, authenticate
health, create heartbeats, or publish registry entries, and it is not wired into
the control server.

Lifecycle mutations and trusted runtime reconciliation remain unimplemented.
The service still starts with an empty in-memory registry and reports no
instances. Plugin activation remains blocked.

The lifecycle manager now has a typed, in-memory orchestration primitive. It generates an immutable instance ID inside Supervisor, asks a compiled-in trusted backend to prepare instance material, accepts a process handle only from that backend, and distinguishes Prepared, Starting, Healthy, Stopping, Stopped, and Failed. Its public status view omits endpoint and credential material. The mTLS health probe is bound to the expected per-instance SPIFFE server identity. This manager is not wired to the control socket or a production backend: there is no trusted package-to-unit configuration/credential-delivery contract yet. It cannot activate or publish a routable instance. The read-only IPC operations remain unchanged.

## Current control API

The control socket uses newline-delimited JSON framing: clients send one complete
JSON object followed by a newline, then read one newline-terminated response.
Each connection carries exactly one request. The client does not need to close
its write side before receiving the response.

The control socket currently exposes only:

- `list`: return allowlisted metadata from the in-memory runtime registry.
- `status`: return allowlisted metadata for one immutable instance ID.

All lifecycle mutations (`provision`, `start`, `stop`, `remove`,
`rotate_identity`) and arbitrary execution are rejected. This is intentional:
package signature verification, systemd provisioning, secret delivery,
per-instance mTLS issuance/revocation, and end-to-end delegation checks are not
implemented yet.

## Security properties

- Linux abstract Unix-domain socket only; the default name is
  `@yvsou-plugin-supervisor-control` and is held in process memory.
- Exact UID and GID authorization using `SO_PEERCRED` for every accepted
  connection. Abstract sockets have no filesystem ACL, so this check is mandatory
  and is never bypassed.
- Core's PHP client now connects to the same abstract socket, verifies the server
  peer credentials (`SO_PEERCRED`) require UID 0 before sending any request, and
  verifies that the response request ID matches the request. The Supervisor
  independently checks Core's exact configured UID/GID. This prevents a local
  process that pre-binds the public abstract name from impersonating the
  Supervisor. The socket name is not a secret or proof of server identity.
- Core requires PHP's `sockets` extension and fails closed if authenticated
  Linux IPC or `SO_PEERCRED` is unavailable.
- No socket file, parent directory, `chmod`, `chown`, stale-file cleanup, or
  filesystem path traversal is involved. The kernel releases the abstract socket
  name when the last reference closes.
- The abstract socket name must begin with `@`, fit the Linux `sun_path` limit,
  and contain only ASCII letters, digits, dot, underscore, or hyphen. A name
  collision causes startup to fail; the Supervisor never attempts to displace an
  existing listener.
- One newline-terminated JSON request frame per connection; the server responds
  without waiting for client EOF or half-close.
- Request frames are bounded to 64 KiB before JSON decoding; missing delimiters,
  empty frames, oversized frames, and invalid UTF-8 are rejected.
- Three-second connection deadline and 64 KiB response limit.
- At most 32 control connections are handled concurrently; excess connections
  are immediately closed to bound goroutine and memory use.
- Strict request JSON decoding: unknown fields, duplicate keys, trailing values,
  invalid UTF-8, and unsupported operations are rejected.
- Running/starting instances whose heartbeat is older than 90 seconds, or more
  than 5 seconds in the future, are reported as `stale`; stale metadata is never
  presented as healthy runtime state. The threshold is a conservative initial
  default and must be aligned with the eventual authenticated heartbeat interval.
- Responses expose only instance ID, plugin slug, status, and heartbeat timestamp;
  endpoints, certificate paths, private keys, credentials, tokens, and DSNs are
  never returned. The Core gateway therefore remains blocked until a separate,
  authenticated mTLS configuration-delivery mechanism is implemented; it must
  not fall back to `.env`, plugin metadata, or a file-backed registry.
- The process refuses to start if the abstract socket name is already bound; it
  never displaces another listener.

## Build and test

From this directory:

```sh
gofmt -w .
go vet ./...
go test -race -count=1 ./...
CGO_ENABLED=0 go build -trimpath -ldflags="-s -w" ./cmd/yvsou-plugin-supervisor
```

## Run

The abstract socket name is fixed in the Linux build as
`@yvsou-plugin-supervisor-control`. Run as root and supply the exact non-root
Core service UID/GID. To enable durable PKI startup recovery, also supply both
`--mtls-trust-domain` and `--mtls-state-dir`; the state directory must be
root-owned and mode 0700. Supplying only one flag is a startup error. These flags
restore issuer/revocation state only and do not enable certificate issuance or
plugin activation:

```sh
./yvsou-plugin-supervisor \
  --allowed-uid 1001 \
  --allowed-gid 1001 \\
  --mtls-trust-domain plugins.example.test \\
  --mtls-state-dir /var/lib/yvsou-plugin-supervisor/pki
```

The numeric identity above is an example only; deployment must resolve the actual
Core service identity. Abstract socket names are not secrets and are not access
controls. Do not treat knowledge of the name as authentication or grant Core
service credentials to plugin workloads.

This implementation is an initial control-plane foundation, not production
activation approval. Core-to-Supervisor authenticated IPC is implemented, but
runtime discovery/reconciliation, lifecycle engine, package verifier, systemd
adapter, durable desired-state handling, secure mTLS configuration delivery,
and certificate authority are still pending.


## Fixed-unit lifecycle adapter foundation

A bounded systemd lifecycle adapter now issues only blocking `start` and
`stop` operations against the fixed `yvsou-plugin@<instance-id>.service`
template. The instance ID is validated before command construction; the
executable and arguments are compiled in, execution has a deadline, and stdout
and stderr are bounded. A strict `MainPID` query is available only as an
internal process-control handle. PID and unit state do not establish identity
or readiness.

This is deliberately not yet a production runtime backend: the adapter is not
wired into the lifecycle manager or IPC. There is no trusted package-to-unit
provisioner, signed-release verifier, protected credential delivery, or
approved unit template deployment contract. Lifecycle IPC mutations remain
rejected, registry publication remains disabled, and plugins remain inactive.


The control protocol now has explicit typed request shapes for `prepare`, `start`, `stop`, `remove`, and `rotate_identity`. Requests are validated but return `lifecycle_disabled`; they cannot invoke lifecycle code. Unknown operations and arbitrary execution remain rejected. This is intentional until the production backend, signed package verification, protected credential delivery, and complete integration tests are ready.

The lifecycle manager now compensates for partial failures: it revokes incomplete prepared identity material, revokes identity after a failed start, and attempts both process stop and identity revocation after a failed authenticated health check. Failed cleanup remains non-routable and can be retried. These manager methods are not wired into IPC. Activation remains disabled. The protocol's lifecycle-disabled response is part of the version-1 control contract.

Failed runtime cleanup is retained as a non-routable `Failed` handle and can be retried. The trusted backend's `Revoke` operation must therefore be idempotent; `Prepare` must roll back resources it created before returning an error. Incomplete identity material whose initial revocation fails is also retained for an explicit cleanup retry. These manager operations remain disconnected from IPC, and activation remains disabled.
