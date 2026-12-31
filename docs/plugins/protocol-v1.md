# YVSOU Plugin Registration and Authentication Protocol v1

Status: normative protocol contract for all independent plugins.

This protocol is language- and framework-neutral. Laravel, native PHP, Java/Spring, plain Java, and future SDKs MUST implement the same wire contract. SDKs are convenience layers only; Core remains the sole registration authority and independently verifies every request.

## Security model

- Each plugin installation generates its own Ed25519 keypair. The private key belongs only to that plugin installation and is stored durably outside its web root with owner-only permissions.
- Core generates a UUID `registration_id`. A plugin slug, display name, IP address, hostname, or URL is never an identity or authenticator.
- HTTPS with normal certificate and hostname validation is mandatory. mTLS is not required.
- The Core Ed25519 public key MUST be pinned out-of-band. A public key returned in a response is informational and MUST match the pinned key before its receipt signature is trusted.
- Approval and API enablement are distinct. `pending` -> `registered` (human approval) -> `enabled` (separate human action). `disabled` is reversible. `revoked` is terminal.
- A plugin may poll for approval indefinitely using separate short-lived outbound requests. It must not hold an HTTP connection open while waiting.
- Every protected request has a fresh Ed25519 signature, timestamp and nonce. Core checks current durable status and scopes on every request. Bearer credentials are short-lived and registration-bound.
- Plugins are separate processes and deployments. Core does not start, stop, restart, signal, or supervise plugin processes. Plugins do not share Core storage, database tables, or private keys.

## Encoding and common rules

- Encoding: UTF-8.
- Base64url: RFC 4648 URL-safe alphabet, padding omitted.
- Ed25519 public key: 32 raw bytes before base64url encoding.
- Ed25519 detached signature: 64 raw bytes before base64url encoding.
- `key_id`: first 32 lowercase hexadecimal characters of SHA-256 over the raw 32-byte Ed25519 public key.
- JSON transcripts are compact JSON with no insignificant whitespace, unescaped slashes and unescaped Unicode (equivalent to PHP `JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE`). Object member order is the exact order shown below; implementations MUST NOT sort keys or reorder members. Transcript strings and arrays contain no floating-point values.
- HTTP request signatures cover the exact request target (path plus query, including query ordering) and SHA-256 of the exact transmitted body bytes. Empty body means zero bytes.
- Timestamps are Unix seconds. Requests outside the Core's allowed clock-skew window are rejected.
- Nonces are cryptographically random Base64url strings (at least 24 random bytes recommended), unique per identity/key and retained by Core for replay protection.
- Core origin/audience is the configured `APP_URL` with trailing slash removed. It is not the plugin URL.

## 1. Initial registration

Plugin generates its Ed25519 keypair locally and sends:

`POST /api/v1/plugins/registrations`

JSON fields, in this exact order for proof construction:

1. `display_name`
2. `description` (empty string if absent)
3. `version` (empty string if absent)
4. `operator` (empty string if absent)
5. `deployment_type` (`local` or `remote`)
6. `requested_scopes` (array of unique scope strings)
7. `public_key` (Base64url)
8. `nonce`
9. `timestamp`
10. `signature` (Base64url)

The signed registration transcript is the compact JSON object:

```json
{"protocol":"yvsou-plugin-registration-v1","details":{"display_name":"Example","description":"","version":"1.0.0","operator":"","deployment_type":"remote","requested_scopes":["identity.read"]},"public_key":"BASE64URL_PUBLIC_KEY","nonce":"RANDOM_BASE64URL_NONCE","timestamp":1800000000}
```

The plugin signs the UTF-8 bytes of that transcript with its Ed25519 private key. Core verifies proof of possession, validates fields, enforces nonce uniqueness, and creates or returns the matching pending registration. Repeating the same key does not create a second identity. A revoked key cannot register again.

Successful response is HTTP 202 JSON with `success: true` and a signed `registration` receipt (see Receipts). Registration does not enable API access.

## 2. Approval polling

`GET /api/v1/plugins/registrations/{registration_id}/status?key_id=...&nonce=...&timestamp=...&signature=...`

The query parameters MUST be encoded with RFC 3986 percent encoding and kept in this order: `key_id`, `nonce`, `timestamp`, `signature`.

The signed transcript is compact JSON with members in this exact order:

```json
{"protocol":"yvsou-plugin-registration-poll-v1","registration_id":"CORE_UUID","key_id":"KEY_ID","nonce":"NONCE","timestamp":1800000000}
```

The plugin signs with its registered Ed25519 private key. Polling returns a Core-signed receipt containing the latest status and approved scopes. Pending may remain pending for days or months. Polling is outbound, short-lived, and can be scheduled with backoff.

## 3. Runtime metadata

`POST /api/v1/plugins/runtime-metadata`

JSON fields: `key_id`, `metadata`, `nonce`, `timestamp`, `signature`.

The signed transcript is:

```json
{"protocol":"yvsou-plugin-runtime-metadata-v1","registration_id":"CORE_UUID","key_id":"KEY_ID","metadata":{"endpoint":"https://plugin.example.test"},"nonce":"NONCE","timestamp":1800000000}
```

Metadata is informational only. Core records the reported IP separately from the observed network source IP. Metadata never establishes identity, grants access, or authorizes Core to initiate a connection to the plugin.

## 4. Signed Core API requests

For every request to a plugin-protected Core route, send:

- `X-Plugin-Registration-Id`
- `X-Plugin-Key-Id`
- `X-Plugin-Timestamp`
- `X-Plugin-Nonce`
- `X-Plugin-Signature`

The signature is Ed25519 over this compact JSON array, in exact order:

```json
["yvsou-plugin-request-v1","GET","/api/v1/plugins/core/identity","SHA256_OF_EXACT_BODY","CORE_UUID","KEY_ID","1800000000","NONCE","https://core.example.test"]
```

Array elements are:
1. protocol version
2. uppercase HTTP method
3. exact path and query
4. lowercase hexadecimal SHA-256 of exact body bytes
5. Core registration UUID
6. key ID
7. timestamp represented as a decimal string
8. nonce
9. Core audience/origin

The first protected route is `GET /api/v1/plugins/core/identity` with scope `identity.read`. Posts routes use `posts.read`. Additional routes must be explicitly mapped to scopes in Core; SDKs must not infer or invent scopes.

## 5. Short-lived bearer credential

After the registration is enabled, request:

`POST /api/v1/plugins/credentials`

This endpoint itself requires a valid signed request. It returns `access_token`, `token_type: Bearer`, `expires_in` (10–300 seconds), and granted `scopes`. Do not log or persist the plaintext bearer. Use it only with a signed request from the same registration/key identity.

Protected requests send both the normal signed-request headers and `Authorization: Bearer <token>`. Core verifies that the bearer registration and key IDs match the signed identity, then intersects credential scopes with current durable approved scopes. Disabled/revoked identities are rejected immediately, even if a bearer has not expired.

## 6. Core-signed receipts

Every registration/poll response includes:

- `registration`: receipt object
- `core_public_key`: Base64url public key (must match the out-of-band pin)
- `signature`: Base64url Ed25519 detached signature over compact JSON serialization of the `registration` object, preserving member order.

Receipt members in order:

`protocol`, `core_key_id`, `registration_id`, `plugin_key_id`, `deployment_type`, `status`, `approved_scopes`, `issued_at`.

The protocol value is `yvsou-plugin-approval-v1`. `core_key_id` is the first 32 lowercase hex characters of SHA-256 over Core's raw Ed25519 public key. Verify the signature with the pinned key, verify `core_key_id`, and verify receipt registration/key IDs match locally persisted identity before accepting status or scopes.

## 7. State transitions

| Current state | Action | New state | API access |
|---|---|---|---|
| pending | Admin approves | registered | No |
| registered | Admin enables | enabled | Yes, granted scopes only |
| enabled | Admin disables | disabled | No |
| disabled | Admin enables | enabled | Yes, granted scopes only |
| any non-revoked state | Admin revokes | revoked | No, terminal |

Approval never implies enablement. Revocation requires a new keypair and a new registration. Plugin process lifecycle is always owner-managed.

## 8. Conformance requirements

Every SDK MUST pass shared protocol vectors and tests for:
- registration transcript bytes and Ed25519 verification;
- poll transcript bytes and query encoding;
- runtime metadata transcript;
- request transcript, raw body hashing, and exact path/query signing;
- Core receipt pinning and signature verification;
- durable identity reuse after restart and fail-closed corruption handling;
- invalid signature, stale timestamp, nonce replay, wrong audience, wrong key, and wrong registration rejection;
- bearer identity binding, expiry, disablement, and revocation;
- approval without enablement.

A SDK is not production-ready merely because it can generate a keypair or submit a registration. It must conform to the complete lifecycle and must not bypass Core verification.


## SDK distribution

The framework-independent PHP implementation is distributed as the standalone Composer package root on the `plugin-sdk-v1` branch of this repository. Its current package baseline is `yvsou/plugin-sdk 1.1.0`. Consuming plugin repositories pin the exact SDK source commit in their Composer package-repository metadata. The SDK includes both protocol primitives and the reusable registration/HTTPS client; plugin-specific adapters should provide only deployment configuration and must not duplicate protocol signing or transcript logic.
