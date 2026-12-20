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

## Core transport configuration

The Core transport is disabled by default. Its administrator-managed settings
are:

- `PLUGIN_SUPERVISOR_TRANSPORT_ENABLED=false` until the host broker and
  workload driver have passed the complete verification suite;
- `PLUGIN_SUPERVISOR_SOCKET_PATH`, outside the application tree;
- `PLUGIN_SUPERVISOR_SOCKET_OWNER_UID` and
  `PLUGIN_SUPERVISOR_SOCKET_GROUP_GID`, matching the root-owned socket;
- `PLUGIN_SUPERVISOR_SIGNING_KEYS_FILE`, containing pinned Ed25519 public
  keys only;
- `PLUGIN_SUPERVISOR_CREDENTIAL_KEYS_FILE`, containing pinned X25519 public
  keys only;
- `PLUGIN_SUPERVISOR_CREDENTIAL_KEY_ID`, selecting the active recipient key;
- `PLUGIN_SUPERVISOR_TRUSTED_OWNER_UID`, the owner expected for the key files
  and their parent directory.

Core rejects socket paths inside the application tree, symlinked path
components, non-root-owned or writable parent directories, and sockets whose
owner, group, or mode differs from the configured values. The credential
delivery service has no HTTP response containing credential data; it returns
only a bounded supervisor result. Do not expose the service directly to
untrusted plugin code or browser requests.

## Authentication, integrity, and replay protection

Unix peer credentials authorize the local caller; they do not authenticate the supervisor's response to Core. Implement both directions of the trust check:

- The supervisor checks the connecting process UID, primary GID, and supplementary-group policy against an administrator-owned allowlist on every accepted connection.
- Core pins the supervisor's public verification key in root-owned deployment configuration. The matching private signing key is readable only by the supervisor identity and is never stored in the Core database, plugin package, or Core environment file.
- Every response includes a detached signature over the exact canonical response payload. Use RFC 8785 JSON Canonicalization Scheme (JCS) and Ed25519. The current Core verifier deliberately accepts a restricted JCS profile only: printable ASCII strings, object keys in ASCII, integers within the interoperable safe range (−9007199254740991 through 9007199254740991), booleans, null, and arrays/objects composed of those values. Floating-point values, non-ASCII strings, and integers outside that range are rejected. The supervisor must sign this exact canonical representation; do not sign an ambiguously ordered or independently re-serialized JSON object.
- Core verifies the signature against the pinned key before trusting any response field. A key identifier selects only from a small administrator-provisioned key set; a response cannot introduce or rotate its own trusted key.
- Key rotation is an out-of-band administrator operation. Never accept an unpinned key delivered over this protocol.

A signed response is not sufficient by itself to authorize activation. Core must also verify that the response matches the outstanding request's request ID, plugin ID, generation, package digest, credential version, and protocol version, and that the verification challenge is fresh and unused. The required supervisor-side durable challenge consumption is not implemented: the current daemon does not perform verification and never returns success. Core's `VerificationChallengeLedger` stores only a challenge hash and supports atomic, scoped, single-use consumption, but it is not wired to a verification orchestrator or response-verification flow. Calling `consume()` records one-time use; it does not authenticate runtime identity or establish health. Before activation is possible, Core must verify the signed response and request bindings first, then consume the challenge, and only then persist a separate verified runtime state in a transaction. Challenges are generated by a cryptographically secure random generator, contain at least 256 bits of entropy, expire within 60 seconds, and are scoped to one plugin, generation, package digest, and credential version.

### Credential envelope

Core now has an opt-in signed Unix-socket transport and a credential-delivery orchestration service. It decrypts the Core-stored configuration only in memory, seals it to an administrator-pinned X25519 recipient key, and sends only the HPKE envelope. The transport request ID is the same ID bound into the envelope AAD. The Go daemon validates envelope fields, journals exact ciphertext bytes, authenticates/decrypts the envelope, immediately zeroes the plaintext buffer, and deliberately returns `unavailable`; it does not install credentials or acknowledge delivery. The HPKE sealer/opener are tested independently, but a shared cross-language test vector and the workload secret broker are still required. Do not enable plugin activation or treat credential submission as successful.

- The supervisor owns a dedicated X25519 HPKE private key. Its public key is provisioned out-of-band into an administrator-managed Core key file, separate from the Ed25519 response-signing key. The private key is never readable by Core or plugin processes.
- Core decrypts the selected database configuration in memory only for this operation, then encrypts the minimal canonical credential payload to the pinned supervisor public key using the implemented Core HPKE sealer: DHKEM(X25519, HKDF-SHA256), HKDF-SHA256, and AES-256-GCM. Generate a fresh ephemeral key for every envelope.
- Authenticated associated data binds the protocol version, request ID, idempotency key, plugin ID, deployment generation, package digest, credential version, and supervisor key ID. The supervisor rejects any mismatch before installing the credential. The envelope has a strict size limit and contains no caller-selected filesystem path or runtime option.
- Core sends only the ciphertext envelope over the authenticated Unix socket. The supervisor authenticates the Core peer, decrypts with its private key, validates every bound field and the monotonic credential version, then installs the secret through the host credential mechanism. It never returns plaintext to Core.
- The supervisor must expose the secret only to the matching workload using a protected runtime credential facility (not yet implemented): systemd credentials for a systemd-managed process, or a read-only Podman secret mount backed by protected runtime storage. A direct process driver must use a dedicated inherited file descriptor or equivalent private channel. Never use argv, environment variables, plugin package files, ordinary temporary files, stdout/stderr, or logs.
- The plugin process necessarily can read its own database credential at runtime. No other plugin, Core response, browser, or unrelated host identity may read it. Core and supervisor must never include plaintext in diagnostics, metrics, traces, health responses, or audit events.

Core now has a `PluginCredentialEnvelopeService` that resolves only administrator-pinned X25519 public keys through `SupervisorCredentialKeyStore` and delegates RFC 9180 base-mode HPKE sealing to `SupervisorCredentialEnvelope` (X25519/HKDF-SHA256/AES-256-GCM). The supervisor has a matching RFC 9180 envelope-opening primitive and strict wire fields for `credential_key_id`, `credential_enc`, and `credential_ciphertext`. The Core request DTO still does not expose credential delivery, and the supervisor does not call the decryptor or store plaintext: the operation remains unavailable until the protected secret broker, workload mounts, signed acknowledgement, and cross-language interoperability tests are complete.

The envelope's associated data and supervisor-side idempotency ledger prevent cross-plugin, cross-generation, cross-key, and replay substitution. Re-delivery of an already-installed version is accepted only as an exact idempotent retry; a different envelope or payload for that version is a conflict. Credential rotation increments the Core credential version, disables routing, invalidates the deployment generation and verification, installs the new version, and requires a fresh isolated connectivity verification before routing can resume. The old credential is retired only after the new version is acknowledged and verified. A failed or ambiguous delivery leaves the plugin disabled.

For non-secret state-changing requests, an idempotency key is unique per operation and generation. The supervisor stores the key, operation, canonical request digest, and terminal result. Reuse with a different request digest is rejected as an idempotency conflict. Repeating the same request returns the original terminal result without repeating side effects. Expired keys are rejected rather than silently treated as new.\n\nThe Go supervisor now opens an exclusive durable journal at startup and routes every state-changing request through it before responding. Semantic digests include the exact credential envelope key ID, encapsulated key, and ciphertext; plaintext is never journaled. In-progress intents are persisted before any external action. Generation and credential-version state is committed only by an explicit successful completion, not by intent creation. The current handlers complete every attempted mutation as `unavailable` and perform no host side effects; interrupted intents remain unavailable and are not replayed. The journal has in-process serialization and a process-wide exclusive writer lock. It does not yet provide per-plugin action locks, host-state reconciliation, or a real workload driver.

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
| deliver_database_credential | credential_version (positive integer), credential_key_id, credential_enc (base64url X25519 encapsulated key), credential_ciphertext (base64url HPKE ciphertext plus tag); strict wire decoding only, handler remains unavailable |
| provision | manifest_digest (lowercase SHA-256 hex); no plugin-supplied launch options |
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
3. `deliver_database_credential`: reserved protocol operation. It must remain rejected until the HPKE implementation, pinned encryption-key store, supervisor credential storage, and leak-prevention tests are complete.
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

Core persists verification challenge hashes in `plugin_runtime_challenges`. Challenge issuance uses 32 cryptographically random bytes and a maximum 60-second lifetime; the stored record is scoped to plugin ID, generation, package digest, and credential version. Issuance and consumption both confirm the scope against the current Core deployment registry, invalidating outstanding challenges after generation or credential rotation. Consumption is a single conditional database update requiring the exact scope, an unexpired record, and a null `consumed_at`, so only one concurrent caller can consume a challenge. Plaintext challenge values are returned only at issuance and are never stored. The signed Unix-socket transport now verifies correlated supervisor responses, but it does not yet consume a challenge as part of that exchange or persist a verified runtime identity. The ledger therefore does not authorize activation.

Core now includes a pinned-key loader and Ed25519 detached-signature verifier. `config/plugin_supervisor.php` reads only the path to an administrator-managed public-key JSON file; the file must be absolute, outside the application tree, readable, and not group/world-writable. Key IDs select only entries already present in that file. The verifier rejects malformed/non-canonical payloads, unsupported JSON numeric forms, untrusted key IDs, invalid signature encodings, and invalid signatures. `verifyResponse()` additionally enforces a closed response field set, the status allowlist, exact request correlation (protocol, request ID, plugin ID, generation, package digest), and exact presence/value parity for credential version. The verifier's canonical JSON implementation is intentionally a restricted JCS profile: printable ASCII strings and keys, safe-range integers, booleans, null, arrays, and objects; floats, non-ASCII strings, and larger integers are rejected.

Core now has an opt-in Unix-domain socket transport for the non-secret protocol operations. It verifies that the socket and every parent directory are administrator-owned, rejects symlinked paths and sockets inside the application tree, sends bounded length-prefixed requests, and accepts only canonical wire responses with a valid Ed25519 signature bound to the exact request context. The transport is disabled by default. The supervisor still returns `unavailable` for every mutation and health operation; only its signed `inspect` result can report `not_found` or a stale generation. The challenge ledger is not yet consumed as part of a verified runtime exchange, and no runtime registry state can be promoted by this transport. Private keys remain outside Core. Key rotation remains an out-of-band administrator operation; plugin activation remains blocked.

Deployment configuration example:

```dotenv
PLUGIN_SUPERVISOR_TRANSPORT_ENABLED=false
PLUGIN_SUPERVISOR_SOCKET_PATH=/run/yvsou-plugin-supervisor/control.sock
PLUGIN_SUPERVISOR_SOCKET_OWNER_UID=0
PLUGIN_SUPERVISOR_SOCKET_GROUP_GID=NUMERIC_CORE_SOCKET_GID
PLUGIN_SUPERVISOR_SIGNING_KEYS_FILE=/etc/yvsou/plugin-supervisor/trusted-signing-keys.json
PLUGIN_SUPERVISOR_TRUSTED_OWNER_UID=0
PLUGIN_SUPERVISOR_CREDENTIAL_KEYS_FILE=/etc/yvsou/plugin-supervisor/trusted-credential-keys.json
```

The referenced file and its parent directory are administrator-created outside the application tree, owned by the configured trusted UID, and not group/world-writable (for example file mode `0600` and directory mode `0700`). Configure `PLUGIN_SUPERVISOR_TRUSTED_OWNER_UID` to that numeric owner UID (normally `0` for a root-managed deployment). Core rejects a missing owner setting, owner mismatch, symlink in any path component, or group/world-writable file or parent directory. Its JSON object maps key IDs to unpadded base64url Ed25519 public keys, each exactly 32 bytes:

```json
{"primary-2026":"BASE64URL_ENCODED_32_BYTE_PUBLIC_KEY"}
```

Core now also has a separate `SupervisorCredentialKeyStore` for administrator-pinned X25519 public keys. It uses the same protected-file owner, path, and permission checks as the Ed25519 signing-key store, but validates 32-byte X25519 public keys and reads only `PLUGIN_SUPERVISOR_CREDENTIAL_KEYS_FILE`. The supervisor can load up to four root-owned private keys and export only their public halves for out-of-band pinning. This enables overlapping key distribution during rotation; it does not yet implement RFC 9180 HPKE or deliver credentials.\n\nDo not place private signing keys in this file. Do not generate or silently trust a key from the Core application. The key store intentionally returns no key when the file is missing, malformed, writable by group/others, inside the application tree, or the key ID is not pinned.

## Filesystem and process policy

The supervisor derives all host paths from a fixed administrator-owned root and the validated plugin ID. It rejects symlinks in every path component and verifies canonical paths remain beneath the configured root.

The runtime receives:
- read-only access to its immutable plugin package;
- write access only to its own private state/data directory;
- its own database credential through the protected runtime credential facility described above;
- only explicitly allowed network access;
- strict CPU, memory, process, file-descriptor, disk, and execution-time limits.

It receives no Core source, Core storage, Core environment, Core application key, Core database credentials, supervisor socket, container socket, host PID namespace, or other plugin directories. It runs as a non-root identity with privilege escalation disabled and a restrictive syscall/security profile.

Plugin-supplied shell scripts, systemd unit files, container specifications, images, entrypoints, environment variable names, host paths, and runtime options are never executed or trusted. Runtime launch policy is administrator-installed and Core-owned.

## Credential lifecycle and rotation

Core stores the complete plugin connection payload encrypted with Laravel's current `APP_KEY`. Core decrypts it only in memory for a credential-delivery operation. It then creates a fresh HPKE envelope for the pinned supervisor encryption key and sends ciphertext—not plaintext—over the authenticated Unix socket. The supervisor decrypts only after peer authorization, validates the bound plugin ID, generation, package digest, key ID, idempotency identity, and monotonically increasing credential version, and stores the secret using the protected host credential mechanism. The supervisor never returns plaintext to Core.

The runtime receives the credential only through its private credential facility. For systemd-managed workloads, use systemd credentials; for Podman workloads, use a read-only secret mount backed by protected runtime storage; a direct process driver must use a dedicated inherited file descriptor or equivalent private channel. Credentials must never appear in argv, environment variables, plugin package files, ordinary temporary files, stdout/stderr, logs, health responses, metrics, traces, or API responses. A plugin can read only its own credential at runtime.

Every database endpoint or password change increments Core's credential version and deployment generation, disables routing, and clears all previous verification state. The supervisor rejects stale versions and conflicting replays. Core accepts only a signed acknowledgement for the exact plugin, generation, package digest, request ID, and credential version. The new credential must pass an isolated connectivity verification before routing can resume. Keep the previous runtime credential available only during a bounded rotation window; retire it after the new version is acknowledged and verified. Any failed or ambiguous delivery leaves the plugin disabled. Never include plaintext credentials in request IDs, exception messages, supervisor logs, health responses, process command lines, or environment variables.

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
