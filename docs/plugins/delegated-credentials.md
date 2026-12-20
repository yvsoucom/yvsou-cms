# Plugin delegated credentials

This branch is stacked on the Core isolation-boundary change; plugin code remains outside the Core PHP process.

## Security contract

- Core authenticates the browser bearer token. The browser token terminates at Core and is never forwarded to a plugin.
- Core may issue a separate Ed25519-signed credential for one plugin and one Core user.
- The credential binds plugin audience, opaque Core user subject, issuer, issue/not-before/expiry timestamps, unique token ID, key ID, and explicit scopes.
- Scopes come only from Core-side plugin policy. A caller cannot request arbitrary scopes.
- Plugins receive only public verification keys. The Ed25519 private key remains in Core's protected secret store and is not derived from APP_KEY.
- Credentials have a maximum lifetime of 120 seconds (default 90 seconds). The issuer requires PHP Sodium and zeroes its in-memory signing-key buffer after signing.
- Core must validate plugin credentials on dedicated plugin-to-Core REST routes and enforce scope plus object-level authorization. A plugin credential must never be accepted by the ordinary browser/API token guard.
- Plugin code must not infer identity from request parameters, browser-supplied headers, or its own database.

## Current implementation boundary

`PluginDelegationGateway` first asks the runtime supervisor to freshly confirm the plugin is allowlisted, desired-running, and healthy before it issues a credential. `DelegatedCredentialIssuer` signs the credential; `DelegatedCredentialVerifier` validates it. `PluginDelegationMiddleware` provides a dedicated plugin-to-Core authentication channel using the `X-Core-Plugin-Delegation` header. It places verified claims in a request attribute and deliberately does not populate Laravel's browser `Auth` guard. The middleware is not registered on any route yet; there is no HTTP issuance endpoint. The readiness check is not a trusted ingress gateway and does not establish that requests are arriving through the Core proxy.

Do not enable PLUGIN_DELEGATION_ENABLED until the isolated runtime supervisor, trusted gateway route, authenticated Core user context, plugin allowlist, and per-plugin REST authorization policy are integrated and tested. Health checks alone are not authorization.

## Key configuration and rotation

- Set PLUGIN_DELEGATION_ACTIVE_KID to a non-secret key identifier.
- Supply PLUGIN_DELEGATION_PRIVATE_KEY as base64-encoded Ed25519 secret-key bytes through Core's protected secret manager/systemd credential channel.
- Configure plugin_delegation.public_keys with base64-encoded public keys keyed by kid.
- During rotation, deploy the new public key to plugin runtimes first, switch Core's active signing key, retain the old public key for at least the maximum credential lifetime plus clock skew, then remove it.
- Never commit private key material, expose it to plugin processes, put it in frontend responses, or log credentials.
- Use distinct keys for development, staging, and production.

## Not yet provided

This change does not provide replay-state storage, HTTP issuance routes, trusted request proxying, route registration, object-level policy mapping, or production secret delivery. The middleware must only protect dedicated plugin-to-Core routes with fixed per-route scopes; controllers must still enforce object-level authorization using the delegated subject. The short lifetime limits exposure but is not a substitute for revocation or request authorization.
