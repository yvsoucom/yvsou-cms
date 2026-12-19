<!--
SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
-->

# Isolated plugin supervisor control protocol

## Status

This is a protocol specification only. It is not an implemented supervisor, credential broker, runtime gateway, or proof of isolation. Core activation must remain blocked until an implementation passes the acceptance tests in `ISOLATED_RUNTIME_LIFECYCLE.md`.

## Trust boundary

The supervisor is a separately installed Linux host service. It is not a Laravel package and is not loaded by Composer. Core communicates with it through a local Unix-domain socket. The socket must not listen on a public TCP interface.

The Core web-process identity receives access only to the fixed control API. It does not receive root privileges, a Docker/Podman socket, a systemd manager socket, or arbitrary command execution. The supervisor exposes no shell, command, unit-file, mount, host-path, image, or environment passthrough operation.

The supervisor validates the connecting process using Unix peer credentials and an administrator-provisioned allowlist. Socket permissions alone are not the complete authorization check. The supervisor accepts requests only from the configured Core service identity and only for registered plugin IDs.

The supervisor itself uses a dedicated host identity and a fixed, administrator-installed runtime policy. If privileged host operations are required, they are implemented as narrow fixed operations inside the supervisor; Core cannot choose an executable, arguments, unit name, UID, mount path, or host path.

## Transport and message envelope

Use a length-delimited UTF-8 JSON message over the Unix socket. Enforce a small maximum frame size (64 KiB), strict JSON decoding, bounded read/write deadlines, and one request per frame. Reject duplicate JSON keys, unknown operation names, unknown fields, invalid encodings, oversized values, and trailing frame data.

Every request contains:
- `protocol`: exact supported protocol version;
- `request_id`: Core-generated UUID for audit correlation;
- `idempotency_key`: unique key for state-changing retries;
- `operation`: one of the fixed operations below;
- `plugin_id`: validated Core plugin identifier;
- `generation`: monotonically increasing deployment generation;
- `package_digest`: immutable SHA-256 digest of the staged package.

Every response contains:
- `protocol`;
- `request_id`;
- `status`: one of `ok`, `rejected`, `not_found`, `conflict`, `stale_generation`, `challenge_invalid`, `challenge_expired`, `unavailable`, or `internal_error`;
- `plugin_id`;
- `generation`: non-negative safe-range integer;
- `package_digest`: exact request package digest;
- `supervisor_instance_id`;
- `observed_at`;
- `key_id`: identifier of a pinned signing key;
- `credential_version`: exact request version when the operation is credential-scoped;
- `signature`: detached Ed25519 signature over the canonical payload excluding this signature field.

Do not include passwords, private keys, bearer tokens, environment contents, raw command output, or arbitrary filesystem paths in responses or logs. Diagnostics are bounded and redacted.


## Authentication, integrity, and replay protection

Unix peer credentials authorize the local caller; they do not authenticate the supervisor's response to Core. Implement both directions of the trust check:

- The supervisor checks the connecting process UID, primary GID, and supplementary-group policy against an administrator-owned allowlist on every accepted connection.
- Core pins the supervisor's public verification key in root-owned deployment configuration. The matching private signing key is readable only by the supervisor identity and is never stored in the Core database, plugin package, or Core environment file.
- Every response includes a detached signature over the exact canonical response payload. Use RFC 8785 JSON Canonicalization Scheme (JCS) and Ed25519. The current Core verifier deliberately accepts a restricted JCS profile only: printable ASCII strings, object keys in ASCII, integers within the interoperable safe range (−9007199254740991 through 9007199254740991), booleans, null, and arrays/objects composed of those values. Floating-point values, non-ASCII strings, and integers outside that range are rejected. The supervisor must sign this exact canonical representation; do not sign an ambiguously ordered or independently re-serialized JSON object.
- Core verifies the signature against the pinned key before trusting any response field. A key identifier selects only from a small administrator-provisioned key set; a response cannot introduce or rotate its own trusted key.
- Key rotation is an out-of-band administrator operation. Never accept an unpinned key delivered over this protocol.

A signed response is not sufficient by itself to authorize activation. Core must also verify that the response matches the outstanding request's request ID, plugin ID, generation, package digest, credential version, and protocol version, and that the verification challenge is fresh and unused. The supervisor persists challenge consumption before returning success. Core persists its own consumed-challenge record before accepting a verification result. Challenges are generated by a cryptographically secure random generator, contain at least 256 bits of entropy, expire within 60 seconds, and are scoped to one plugin, generation, package digest, and credential version.

The response envelope additionally includes key ID, package digest, and credential version (when applicable). The verify request includes credential version and a one-time challenge. A future `deliver_database_credential` request is specified to include credential version and a secret payload encrypted to a supervisor public encryption key pinned in administrator-owned Core configuration. The encryption key is distinct from the signing key. The supervisor would decrypt only after peer authorization and validate plugin, generation, and monotonic credential version. This operation is intentionally absent from the current `SupervisorRequest` allowlist: envelope encryption, the pinned supervisor encryption key, and the credential broker are not implemented. No plaintext credential delivery path exists yet.

For non-secret state-changing requests, an idempotency key is unique per operation and generation. The supervisor stores the key, operation, canonical request digest, and terminal result. Reuse with a different request digest is rejected as an idempotency conflict. Repeating the same request returns the original terminal result without repeating side effects. Expired keys are rejected rather than silently treated as new. Secret-delivery retries use a new envelope-encryption operation but the same logical idempotency identity; the supervisor ensures a credential version is installed at most once.

## Canonical request and response contracts

The following field sets are closed schemas. Implementations reject missing required fields, unknown fields, duplicate JSON object keys, null where a value is required, wrong JSON types, non-canonical identifiers, and values outside stated bounds. No operation accepts arbitrary nested configuration objects.

Common request fields:

| Field | Type and constraint |
| --- | --- |
| protocol | Integer; exact supported version |
| request_id | UUIDv4 string |
| idempotency_key | UUIDv4 string; required for state-changing operations |
| operation | One of the fixed operation names |
| plugin_id | Canonical registered plugin identifier, 1–64 ASCII characters |
| generation | Non-negative integer, bounded to 9007199254740991 for canonical JSON interoperability |
| package_digest | Lowercase 64-character SHA-256 hex string |

Operation-specific request fields:

| Operation | Additional fields |
| --- | --- |
| inspect, health, stop, remove_code | None |
| deliver_database_credential | Not enabled in the current implementation; reject until the encryption key store and credential broker are deployed |
| provision | manifest_digest (lowercase SHA-256 hex); no plugin-supplied launch options |
| deliver_database_credential | credential_version (positive integer), encrypted_credential (base64url string, maximum 16 KiB) |
| verify | credential_version (positive integer), challenge (base64url string encoding 32 random bytes) |

Common response fields:

| Field | Type and constraint |
| --- | --- |
| protocol | Exact supported integer version |
| request_id | Exact request UUID |
| status | One of `ok`, `rejected`, `not_found`, `conflict`, `stale_generation`, `challenge_invalid`, `challenge_expired`, `unavailable`, `internal_error` |
| plugin_id | Exact request plugin ID |
| generation | Exact request generation (safe-range integer) |
| package_digest | Exact request digest |
| credential_version | Exact request credential version when applicable |
| supervisor_instance_id | Supervisor-generated opaque identifier |
| observed_at | RFC 3339 UTC timestamp |
| key_id | Pinned signing-key identifier |
| signature | Detached signature over the canonical response without this field |

Responses must not contain arbitrary maps, URLs, host paths, process identifiers, command output, stack traces, or secret material. Error codes are stable protocol values; detailed diagnostics remain in protected supervisor audit logs and are correlated by request ID.

## Connection and failure behavior

Open a fresh Unix socket connection for each request. Do not pool connections across privilege changes or long-lived workers. Validate that the configured socket path is absolute and beneath the administrator-owned runtime-control directory, that the final path is a Unix socket, and that no path component is a symlink. The client must not accept TCP URLs, DNS names, relative paths, or socket paths supplied by HTTP requests, plugin metadata, or database values.

Use a maximum 64 KiB frame, bounded connect timeout, and bounded read/write deadlines. Read exactly the declared frame length; reject truncation, additional bytes, malformed UTF-8, invalid JSON, duplicate keys, and trailing data. Close the connection on every parse, schema, signature, correlation, or timeout failure. Never retry a state-changing operation with a new idempotency key merely because the original response timed out; first reconcile using inspect and the original operation identity.

The Core adapter must expose typed outcomes (success, rejected, unavailable, protocol_error) rather than raw response arrays to controllers. All non-success outcomes are non-routable. Do not log encrypted or plaintext credential payloads, signature input containing secrets, socket contents, or raw exception messages that may include transport buffers.

## Fixed operations

The first protocol version supports only:

1. `inspect`: return the supervisor's recorded state for the exact plugin ID and generation. It must not start or modify a workload.
2. `provision`: stage the exact validated package digest and create a disabled runtime from administrator-installed policy. It is idempotent for the same idempotency key and generation.
3. `deliver_database_credential`: accept a bounded secret payload over the authenticated local socket, bind it to plugin ID, generation, and credential version, and store it using the host's protected credential mechanism. Never write it into argv, environment variables, plugin files, ordinary logs, or a world-readable temporary file.
4. `verify`: issue or validate a single-use, short-lived runtime challenge and return the identity observed by the supervisor. Verification binds plugin ID, generation, package digest, runtime instance, protocol, and database credential version.
5. `stop`: remove the runtime from service discovery first, then stop the exact registered workload. A stop request for an older generation must not stop a newer generation.
6. `remove_code`: remove only the staged code for the exact plugin generation after the supervisor confirms that generation is stopped and unroutable. It never deletes database data.
7. `health`: return bounded runtime health metadata for the exact registered generation. Health alone never creates or renews activation authorization.

There is deliberately no `exec`, `run_command`, `set_url`, `mount_path`, `set_image`, `set_user`, `delete_database`, or arbitrary `proxy` operation.

## Runtime identity

The supervisor generates a cryptographically random runtime instance ID. It records the plugin ID, generation, package digest, runtime policy version, protocol version, and database credential version in its own protected state.

A runtime is not trusted because it returns its own plugin name or an HTTP 200 response. The supervisor obtains identity through a protected local channel and validates a Core-generated single-use challenge. Challenges expire quickly, are invalidated after use, and are bound to the current generation and credential version.

Core records the supervisor instance ID and verification result. Restart, package replacement, credential rotation, policy change, or supervisor identity change invalidates the prior result.


## Core replay-protection implementation status

Core persists verification challenge hashes in `plugin_runtime_challenges`. Challenge issuance uses 32 cryptographically random bytes and a maximum 60-second lifetime; the stored record is scoped to plugin ID, generation, package digest, and credential version. Issuance and consumption both confirm the scope against the current Core deployment registry, invalidating outstanding challenges after generation or credential rotation. Consumption is a single conditional database update requiring the exact scope, an unexpired record, and a null `consumed_at`, so only one concurrent caller can consume a challenge. Plaintext challenge values are returned only at issuance and are never stored. This ledger is currently not wired into a supervisor transport or response-verification flow and does not authorize activation.

Core now includes a pinned-key loader and Ed25519 detached-signature verifier. `config/plugin_supervisor.php` reads only the path to an administrator-managed public-key JSON file; the file must be absolute, outside the application tree, readable, and not group/world-writable. Key IDs select only entries already present in that file. The verifier rejects malformed/non-canonical payloads, unsupported JSON numeric forms, untrusted key IDs, invalid signature encodings, and invalid signatures. `verifyResponse()` additionally enforces a closed response field set, the status allowlist (`ok`, `rejected`, `not_found`, `conflict`, `stale_generation`, `challenge_invalid`, `challenge_expired`, `unavailable`, `internal_error`), exact request correlation (protocol, request ID, plugin ID, generation, package digest), and exact presence/value parity for credential version. The verifier's canonical JSON implementation is intentionally a restricted JCS profile: printable ASCII strings and keys, safe-range integers, booleans, null, arrays, and objects; floats, non-ASCII strings, and larger integers are rejected.

This is verification infrastructure only. No supervisor transport invokes it, no challenge is consumed as part of a verified exchange, and no runtime registry state can be promoted by it. Private keys remain outside Core. Key rotation remains an out-of-band administrator operation; the protocol is not enabled and plugin activation remains blocked.

Deployment configuration example:

```dotenv
PLUGIN_SUPERVISOR_SIGNING_KEYS_FILE=/etc/yvsou/plugin-supervisor/trusted-signing-keys.json
PLUGIN_SUPERVISOR_TRUSTED_OWNER_UID=0
```

The referenced file and its parent directory are administrator-created outside the application tree, owned by the configured trusted UID, and not group/world-writable (for example file mode `0600` and directory mode `0700`). Configure `PLUGIN_SUPERVISOR_TRUSTED_OWNER_UID` to that numeric owner UID (normally `0` for a root-managed deployment). Core rejects a missing owner setting, owner mismatch, symlink in any path component, or group/world-writable file or parent directory. Its JSON object maps key IDs to unpadded base64url Ed25519 public keys, each exactly 32 bytes:

```json
{"primary-2026":"BASE64URL_ENCODED_32_BYTE_PUBLIC_KEY"}
```

Do not place private signing keys in this file. Do not generate or silently trust a key from the Core application. The key store intentionally returns no key when the file is missing, malformed, writable by group/others, inside the application tree, or the key ID is not pinned.

## Filesystem and process policy

The supervisor derives all host paths from a fixed administrator-owned root and the validated plugin ID. It rejects symlinks in every path component and verifies canonical paths remain beneath the configured root.

The runtime receives:
- read-only access to its immutable plugin package;
- write access only to its own private state/data directory;
- its own database credential through the protected credential channel;
- only explicitly allowed network access;
- strict CPU, memory, process, file-descriptor, disk, and execution-time limits.

It receives no Core source, Core storage, Core environment, Core application key, Core database credentials, supervisor socket, container socket, host PID namespace, or other plugin directories. It runs as a non-root identity with privilege escalation disabled and a restrictive syscall/security profile.

Plugin-supplied shell scripts, systemd unit files, container specifications, images, entrypoints, environment variable names, host paths, and runtime options are never executed or trusted. Runtime launch policy is administrator-installed and Core-owned.

## Credential delivery

Core decrypts the selected plugin database configuration only for the delivery operation and sends it over the authenticated local socket. The supervisor validates the plugin ID, generation, and monotonically increasing credential version before accepting it. It must reject stale versions and replayed idempotency keys.

The supervisor stores credentials using a protected host credential mechanism and exposes them only to the matching runtime. The runtime acknowledges the exact credential version over its protected channel. Core clears `verified_at` and removes routing eligibility on every credential change. Credential rotation must verify the new credential before retiring the old credential.

Do not include database passwords in request IDs, exception messages, supervisor logs, health responses, process command lines, or environment variables.

## Ordering and concurrency

- Provision and stop operations are idempotent by plugin ID, generation, package digest, and idempotency key.
- State-changing operations for one plugin are serialized by a supervisor-owned per-plugin lock.
- A stale generation can never overwrite or stop a newer generation.
- The supervisor persists desired and observed state before acknowledging a successful state transition.
- On supervisor restart, all workloads are treated as unverified until reconciliation and fresh challenge verification complete.
- Core must time out and fail closed if the supervisor is unavailable, returns an unknown protocol, or reports ambiguous state.

## Audit and acceptance

Record operation, actor identity, plugin ID, generation, digest, request ID, idempotency key, outcome, supervisor instance ID, and timestamp. Never record secret payloads.

Before enabling this protocol in production, tests must demonstrate:
- public network access to the control socket is impossible;
- an unapproved OS identity cannot call the control API;
- an approved Core identity cannot execute arbitrary host commands or choose arbitrary paths;
- unknown fields, oversized frames, replayed idempotency keys, stale generations, and expired challenges are rejected;
- one plugin cannot inspect, stop, or access another plugin's workload or credential;
- credential versions are monotonic and secret values never appear in logs, argv, or environment;
- a supervisor restart invalidates all previous runtime verification;
- runtime package mounts are read-only and Core paths/secrets are inaccessible;
- disable removes routing before stopping the process;
- code removal cannot delete plugin database data.
