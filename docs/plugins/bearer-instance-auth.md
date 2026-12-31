# Plugin instance authentication

Core and each plugin communicate over HTTPS. mTLS is not required. Plugin
identity is a Core-generated registration UUID bound to an Ed25519 public
key; a plugin slug, IP address, process ID, or deployment location is not
the cryptographic identity.

## Credentials

- Plugin signing key: persistent Ed25519 private key held by the independent
  plugin runtime. It proves identity during registration and signs
  credential-issuance requests.
- Plugin bearer: random, opaque, short-lived credential (maximum 300 seconds)
  bound to registration UUID, key fingerprint, and granted scopes. Core
  stores only a hash and checks current registration status and scopes on
  every protected request.
- Optional encryption key: separate X25519 key pair for sealed delivery.
- User delegation bearer: separate, short-lived, one-time credential for a
  specific user and plugin operation. It is not plugin identity and cannot
  authorize administrative operations.

## Restart behavior

Plugins manage their own process restarts and recovery. A process restart
does not change registration when the same private key is retained safely.
Core restart does not require process discovery or Supervisor reconstruction;
durable registration records remain the authorization source. Short-lived
bearers may need reissuing after cache loss or expiry.

## Disable and revoke

Disable immediately blocks credential issuance and existing plugin bearers
because each request rechecks current registration status. Scopes are
retained for later re-enable. Revoke permanently invalidates the identity
and clears scopes. Neither action stops or signals a plugin process.

## Required middleware

Plugin-facing Core routes must explicitly apply plugin.signature,
plugin.bearer, and plugin.scope:<scope> on every request. The signature
identity and bearer identity must match. Signed bootstrap operations use
plugin.signature without a bearer.
Do not apply these middleware to ordinary user/admin routes or treat plugin
credentials as user sessions. Routes without an explicit plugin scope are
not available to plugins.

## Operational requirements

Nonce and bearer caches must be shared by all Core workers. Production must
use a shared cache such as Redis or database; array cache is test-only.
Never expose tokens in URLs, frontend code, logs, or error responses. The
legacy plugin slug introspection contract is separate from registered
identity proof.
