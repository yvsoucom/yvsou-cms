# Plugin public-key authentication and authorization

Status: partial implementation. The Ed25519 registration proof, file-backed
plugin identity/approval records, Core-signed registration receipts, signed
runtime metadata submission, and atomic nonce-claim service are implemented.
The Core plugin process Supervisor and process-control architecture have been
removed by design. Plugins manage their own processes independently. Complete
inbound request middleware/token issuance, reversible disable workflow, admin
management UI, and end-to-end security tests remain unfinished. Plugin
activation remains disabled.

## Trust model

Core owns plugin identity and authorization only. It does not own, discover,
start, stop, restart, or reconcile plugin processes and has no runtime process
registry. Local and remote plugins are independent applications with the same
security contract. Each owns its runtime, code, dependencies, configuration,
data, frontend, and REST API. Plugin PHP is never loaded into Core.

A plugin's Ed25519 key proves possession of its registered identity. It does
not prove a process ID, machine, IP address, or deployment location. Core
records the observed connection address as metadata only. HTTPS is required;
mTLS is not required.

## Key separation

- Ed25519 key pair: proof of possession and request signatures.
- X25519 key pair: optional sealed delivery; never reuse Ed25519 keys.
- HTTPS: transport confidentiality and server authentication.
- Short-lived bearer credential: authorization, bound to plugin identity and
  key generation. A bearer token alone is not proof of identity.

Private keys are generated and retained by the plugin runtime. They must never
be sent to Core or appear in logs, process arguments, or ordinary environment
variables.

## Registration protocol

The initial registration API is POST /api/v1/plugins/registrations. A plugin
generates its own Ed25519 key pair, chooses a random base64url nonce,
timestamps the request, and signs the canonical JSON transcript containing
protocol, plugin slug, deployment type, public key, nonce, and timestamp.
Core verifies proof of possession and replay protection, then persists the
public key as pending. The endpoint returns a Core-signed receipt describing
the current approval state.

A Core administrator reviews pending records through the protected
/api/v1/admin/plugin-registrations endpoint and approves a record with
explicit scopes through
POST /api/v1/admin/plugin-registrations/{id}/approve. A plugin can check
current approval by submitting a fresh registration request signed by the
same key. Only approved registrations may submit signed runtime metadata to
POST /api/v1/plugins/runtime-metadata.

The Core Ed25519 secret key is supplied out-of-band through
PLUGIN_CORE_SIGNING_SECRET_KEY as a base64url-encoded 64-byte sodium secret
key. Plugins must pin the matching Core public key independently. Never
accept an arbitrary public key returned alongside a receipt as a trust anchor.
The protocol identifiers are yvsou-plugin-registration-v1,
yvsou-plugin-approval-v1, and yvsou-plugin-runtime-metadata-v1.

## Signed request format

Every plugin-to-Core request carries:
- Authorization: Bearer short-lived plugin token
- X-Plugin-Instance: stable registered identity identifier
- X-Plugin-Key-Id: registered key generation or fingerprint
- X-Request-Timestamp: Unix seconds
- X-Request-Nonce: random unique value
- X-Content-SHA256: hexadecimal SHA-256 of the exact body
- X-Plugin-Signature: base64url Ed25519 signature

The signature covers a versioned canonical representation of HTTP method,
canonical path and query, body digest, plugin identity, key ID, timestamp,
nonce, and intended Core audience. Reject ambiguous paths, duplicate
security headers, invalid encodings, oversized bodies, and unsupported
content types.

The inbound guard must verify token validity and identity binding, current
registration status, registered key and key generation, signature, timestamp
skew, nonce uniqueness, exact endpoint/method allowlist, per-plugin scope,
payload schema, and rate limits. Nonces must be stored atomically with a TTL
and scoped to the identity/key generation. Replays, disabled or revoked
identities, wrong audiences, and missing scopes fail closed.

## Authorization and administrative controls

Registration authenticates an identity; it does not grant broad API access.
Scopes are granted by Core administrators for the exact registered plugin
identity. Every route has an explicit method/path/scope mapping. Deny by
default. Plugin credentials cannot authenticate as ordinary users or call
admin, registry, package-installation, or arbitrary Core routes.

- **Enable/approve:** grant the approved scopes to a pending or disabled
  identity, subject to its registration state.
- **Disable:** immediately suspend authorization while retaining the identity
  and its prior grant for later re-enablement.
- **Revoke:** permanently invalidate the identity; a new identity and
  registration are required to return.

Disable and revoke are authorization changes only. They never stop or signal
the plugin process. Every protected request must be rejected at Core's API
guard when the current identity is disabled or revoked. Do not trust a cached
status beyond the explicitly bounded token lifetime; revocation/disable must
invalidate existing credentials at the authorization boundary.

## Operational requirements

- Keep the file-backed identity registry outside the public web root and do
  not mount it into plugin processes.
- Back up the registry as security-critical state; losing it loses approval
  and revocation records.
- The file store is for one Core host using a local filesystem. Multi-host
  deployments need a shared storage and locking design.
- The nonce replay cache is a separate atomic cache dependency shared by all
  Core workers.
- Do not expose private keys, bearer credentials, endpoints, or key material
  in admin status responses or logs.
- Apply request-size limits, timeouts, constant-time comparisons where
  applicable, generic external errors, and security audit events.

## Current implementation boundary

The file-backed identity/approval registry is stored under
storage/app/private/plugin-registrations/registry.json by default
(configurable with PLUGIN_REGISTRATION_PATH). It stores plugin public keys
and approval information only; it is not a process registry. A stable sidecar
lock serializes updates; writes use a same-directory temporary file and
atomic rename. Corrupt or inaccessible storage fails closed.

The registration endpoints are not yet a complete plugin authentication
gateway: short-lived token issuance, signed request middleware on
plugin-facing Core routes, polling, key rotation/revocation UX, and the
complete admin authorization workflow remain unfinished. The legacy
/api/v1/plugins/{plugin}/introspect endpoint remains unavailable until the
complete identity-based authentication path is connected. Keep activation
disabled until the authorization path and adversarial tests pass.
