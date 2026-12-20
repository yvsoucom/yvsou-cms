# Isolated plugin REST integration

## Trust boundary

Core remains the only browser-facing authentication authority. It mints a random,
short-lived delegation credential for the authenticated user and one plugin
instance. The database stores only its SHA-256 hash, plugin audience, narrow
operation scope, and expiry. Core revokes and deletes the credential after the
plugin request completes. It cannot authenticate against ordinary Core API
routes.

A plugin verifies the credential by calling:

`POST /api/v1/plugins/{plugin}/introspect`

with the delegation credential as its bearer token. Core returns only the
initiating Core user ID, exact audience, allowed scopes, and expiry. The plugin
must reject a mismatched audience or missing operation scope. It must not accept
a browser's personal Core token or a user ID from the request payload as proof
of identity.

## mTLS lifecycle

The required instance identity, private-PKI, provisioning, renewal, rotation, revocation, compromise recovery, auditing, and activation requirements are defined in [mTLS identity and certificate lifecycle](mtls-lifecycle.md). This lifecycle is a prerequisite, not a claim that certificate automation or mTLS deployment is already complete.

## Core-to-plugin mTLS client

The Core gateway now requires a distinct client certificate, private key, and
CA bundle for each configured plugin instance. It presents the client
certificate on every HTTPS connection and validates the plugin server
certificate against the configured CA bundle. Normal hostname verification
remains enabled. Redirects are disabled, so credentials cannot be forwarded to
a different origin.

Configure these paths through deployment secrets, not committed files:

- `EDUPLUGIN_MTLS_CLIENT_CERT`
- `EDUPLUGIN_MTLS_CLIENT_KEY`
- `EDUPLUGIN_MTLS_CA_BUNDLE`
- `MONEYPLUGIN_MTLS_CLIENT_CERT`
- `MONEYPLUGIN_MTLS_CLIENT_KEY`
- `MONEYPLUGIN_MTLS_CA_BUNDLE`

The private key must be readable by the Core runtime user only (mode `0400`
or `0600` on POSIX). Certificate and CA files must be readable absolute file
paths. The gateway fails closed if any file is missing or unreadable. Never
reuse one client certificate across plugin instances. The configured CA bundle
must be the trust anchor set for the intended plugin server identity; do not
use a broad system trust bundle as a substitute for the private plugin PKI.

This implements only Core's outbound mTLS client behavior. It does not create
a CA, issue certificates, provision plugin keys, or configure the inbound
Core listener. It also does not make the current plugin runtimes mTLS-capable.
Keep both plugin enable flags false until the full bidirectional lifecycle and
end-to-end identity checks are deployed.

## Plugin instance authentication gap

The one-time delegation credential proves the initiating Core user and limits
the credential to one plugin audience and one successful introspection. It
does **not** authenticate which network caller is performing that first
introspection. A party that steals the credential before the legitimate plugin
uses it could win the first-use race. One-time consumption limits replay after
that point; it does not solve first-use theft.

Therefore, the current bearer-only introspection exchange is not a complete
plugin-instance authentication protocol. Do not enable
`EDUPLUGIN_ENABLED` or `MONEYPLUGIN_ENABLED` in production. Before activation,
both directions must authenticate the peer instance (for example, with
per-instance mTLS identities or a request-signing protocol with timestamps,
nonces, replay storage, and securely provisioned per-instance keys). Any
identity asserted through proxy headers must be stripped at the public edge and
re-injected only by a trusted ingress that the application explicitly
authenticates. A client-supplied plugin ID or forwarded-certificate header is
not proof of instance identity.

The isolated plugin repositories currently fail closed for plugin-to-Core
API calls until that protocol and runtime identity provisioning exist.

## Core-to-plugin operations

Core calls only endpoints resolved from `config/plugins.php`:

- `POST /api/v1/core/shortcodes/render` with `shortcodes.render`
- `POST /api/v1/core/filters/apply` with `filters.apply`

Shortcode response contract: JSON object with a string `html` field. Core
sanitizes the returned markup with HTMLPurifier before rendering it. Slash
namespaced shortcodes such as `[eduplugin/course-list]` are dispatched from
the normal Core shortcode rendering path.

Filter response contract: JSON object with a `value` field. Core accepts only
JSON-compatible scalar, array, or null values; returned strings are sanitized.
Slash-namespaced filters such as `eduplugin/course-count` are routed to the
isolated plugin filter endpoint. Unqualified filters remain Core-owned.

The gateway requires HTTPS, mutual TLS client credentials, disables redirects,
uses short connect/total timeouts, rejects non-JSON or oversized responses,
and never reads endpoints from shortcode attributes or request data.

## Current functional slice

EduPlugin currently implements:
- `[eduplugin/course-list]`: lists only courses whose
  `core_owner_user_id` matches the authenticated Core subject.
- `eduplugin/course-count`: returns that same user's course count.

MoneyPlugin currently implements:
- `[moneyplugin/account-summary]`: lists only the authenticated Core user's
  own account codes, currencies, and statuses.
- `moneyplugin/account-count`: returns that same user's account count.

Both runtimes initialize only the minimum plugin-owned tables needed for
those read operations. HTML values are escaped in the plugin and sanitized
again by Core. The isolated repositories' PHP syntax/unit checks pass. Core's
latest complete PHP, PHPUnit, frontend unit, build, and browser test run passed
before the final namespaced-filter test addition; that latest change is being
checked by CI.

## Explicitly not enabled

The current vertical slices are read-only. Course creation/editing, Core
domain membership-dependent EduPlugin operations, exam authoring, question
banks, attempts, grading, MoneyPlugin account provisioning, ledger posting,
balance calculation, payment orders, callbacks, settlement, refunds, and
legacy financial-data import remain disabled.

The plugin-to-Core delegated API exchange and authenticated domain-membership
client are not implemented yet. Do not infer domain membership from ownership
or from a shortcode request. Do not enable either plugin in production until
that bidirectional identity contract and its object-level authorization tests
are complete.

## Local configuration

Set `EDUPLUGIN_BASE_URL` and `MONEYPLUGIN_BASE_URL` to trusted HTTPS service
origins. Configure the six per-instance mTLS paths above through deployment
secrets. Keep both `*_ENABLED` flags false until their complete activation
gates pass. Each plugin's isolated development compose file also requires
`CORE_API_BASE_URL` pointing to the HTTPS Core origin for token introspection.
