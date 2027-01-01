# Plugin public-key authentication and authorization

Status: human-reviewed registration, signed status polling, Core-signed
receipts, signed runtime metadata, Ed25519 request authentication, atomic
nonce claims, and short-lived bearer issuance/validation are implemented on
dev-4. Protected application routes must explicitly opt into plugin bearer
and scope middleware before plugin activation is enabled. Keep activation
disabled until route mapping and adversarial end-to-end tests pass.

## Trust model

Core owns plugin identity and authorization only. It does not manage plugin
processes. Local and remote plugins are independent applications with the
same security contract. Each owns its runtime, code, dependencies,
configuration, data, frontend, and REST API. HTTPS is required; mTLS is not
required. IP addresses are metadata, never identity.

## Identity and registration

A plugin generates an Ed25519 key pair and retains its private key. The
public-key fingerprint is SHA-256(public key), truncated to 32 hexadecimal
characters. Core creates a random UUID registration ID. A plugin slug is not
part of the cryptographic registration identity.

POST /api/v1/plugins/registrations accepts display name, description,
version, operator, deployment type, requested scopes, public key, nonce,
timestamp, and signature. The plugin signs the canonical transcript:
protocol yvsou-plugin-registration-v1, normalized details, public_key,
nonce, and timestamp. Core verifies proof of possession, validates inputs,
claims the nonce atomically, and durably records a pending request. It
returns a Core-signed receipt containing registration UUID, key fingerprint,
deployment type, state, and scopes. Duplicate submissions by the same public
key return the existing non-revoked identity; revoked keys cannot register
again.

## Human approval and completion

The plugin does not hold a thread or HTTP connection open while waiting for
human review. It periodically polls:
GET /api/v1/plugins/registrations/{registration_id}/status

The poll includes key_id, nonce, timestamp, and an Ed25519 signature over
the yvsou-plugin-registration-poll-v1 transcript. Core checks registration/key
binding and replay protection, then returns a fresh signed receipt reflecting
the current durable state. Plugin clients should use backoff; approval can
take days or months.

The Core admin menu presents pending requests and their supplied identity,
operator, deployment, version, requested scopes, key fingerprint, and
runtime metadata. An administrator explicitly approves selected requested
scopes. Approval changes pending to registered: identity registration is
complete, but Core API access remains disabled. The administrator must then
separately select Enable Plugin.

## Four administrative actions

- Approve Registration: accepts the identity and selected requested scopes;
  state becomes registered; no protected Core API access is granted.
- Enable Plugin: changes registered or disabled to enabled.
- Disable Plugin: changes enabled to disabled, immediately denying Core API
  access while preserving identity and granted scopes.
- Revoke: terminally changes identity to revoked and clears scopes.

These actions never start, stop, signal, restart, or otherwise control a
plugin process. A revoked identity cannot be re-enabled.

## Runtime metadata

An approved identity may submit signed runtime metadata to
POST /api/v1/plugins/runtime-metadata. The signature covers the
yvsou-plugin-runtime-metadata-v1 transcript, registration ID, key ID,
metadata, nonce, and timestamp. Core records reported IP and observed source
IP separately. Runtime endpoints must use HTTPS. Metadata does not establish
identity or enable access.

## Signed request authentication and bearer credentials

To obtain a short-lived bearer, an enabled plugin signs a request to
POST /api/v1/plugins/credentials using PluginRequestSignature::message.
The signature binds HTTP method, exact path and query, SHA-256 of the exact
body, registration UUID, key ID, timestamp, nonce, and configured Core
audience. Required headers are X-Plugin-Registration-Id,
X-Plugin-Key-Id, X-Plugin-Timestamp, X-Plugin-Nonce, and
X-Plugin-Signature.

Core checks current enabled identity, registered key, signature, timestamp,
audience, and atomic nonce claim before issuing a random short-lived bearer
(maximum 300 seconds). The token is stored hashed and bound to registration
ID, key ID, and approved scopes.

Protected plugin-facing routes must explicitly use plugin.signature,
plugin.bearer, and plugin.scope:<scope> on every request. The bearer middleware checks durable current
registration state on every request and intersects token scopes with current
grants. Disable and revoke therefore invalidate existing credentials
immediately. Do not put plugin bearer middleware on ordinary user/admin
routes or allow plugin credentials to become user sessions. Deny by default;
each plugin-facing route needs an explicit scope and method/path mapping.

The middleware aliases are plugin.signature, plugin.bearer, and plugin.scope.
The signature middleware runs before bearer validation on every protected
plugin request; the bearer identity must match the signed registration ID
and key ID.

## Key and secret handling

The Core Ed25519 secret key is supplied out-of-band through
PLUGIN_CORE_SIGNING_SECRET_KEY as a base64url-encoded 64-byte sodium secret
key. Plugins must pin the matching Core public key independently. Never
trust an arbitrary public key returned alongside a receipt as a new trust
anchor. Ed25519 keys prove identity; optional X25519 keys are separate.

## Operational requirements

- Keep the file-backed registry outside the public web root and never mount
  it into plugin processes.
- Back up registry state as security-critical data.
- The file store is suitable for one Core host on a local filesystem; a
  multi-host deployment requires shared durable storage and locking.
- Nonce and bearer caches must be shared across Core workers (Redis or
  database in production); local array cache is test-only.
- Fail closed when registry, signing key, or cache is unavailable.
- Never log private keys, bearer tokens, or signed credential headers.
- ZIP inspection remains separate from identity, authorization, and runtime.

## Activation gate

Keep plugin activation disabled until actual plugin-facing Core API routes
are explicitly mapped to plugin bearer/scope middleware and end-to-end
tests prove pending, registered, disabled, revoked, replayed, expired,
wrong-audience, wrong-key, and insufficient-scope requests are rejected.
