# Isolated plugin REST integration

## Trust boundary

Core remains the only browser-facing authentication authority. It mints a random,
short-lived delegation credential for the authenticated user and one plugin
instance. The database stores only its SHA-256 hash, plugin audience, narrow
operation scope, and expiry. The credential is revoked and deleted after the
plugin request completes. It cannot authenticate against ordinary Core API
routes.

A plugin verifies the credential by calling:

`POST /api/v1/plugins/{plugin}/introspect`

with the delegation credential as its bearer token. Core returns only the
initiating Core user ID, exact audience, allowed scopes, and expiry. The plugin
must reject a mismatched audience or missing operation scope. It must not accept
a browser's personal Core token or a user ID from the request payload as proof
of identity.

## Core-to-plugin operations

Core calls only endpoints resolved from `config/plugins.php`:

- `POST /api/v1/core/shortcodes/render` with `shortcodes.render`
- `POST /api/v1/core/filters/apply` with `filters.apply`

Shortcode response contract: JSON object with a string `html` field. Core
sanitizes the returned markup with HTMLPurifier before rendering it.

Filter response contract: JSON object with a `value` field. Core accepts only
JSON-compatible scalar, array, or null values; returned strings are sanitized.

The gateway requires HTTPS, disables redirects, uses short connect/total
timeouts, rejects non-JSON or oversized responses, and never reads endpoints
from shortcode attributes or request data.

## Current readiness

Both plugin repositories now verify the Core delegation audience and scope in
their standalone runtime router. Their shortcode/filter business handlers still
return `503 business_handler_not_ready`; this is intentional. The isolated
runtime health endpoint proves process/database connectivity, not feature
readiness. Keep both Core instance flags false until the real EduPlugin and
MoneyPlugin handlers, plugin-owned database operations, and end-to-end tests
are implemented.

## Local configuration

Set `EDUPLUGIN_BASE_URL` and `MONEYPLUGIN_BASE_URL` to the trusted HTTPS
service origins. Enable an instance only after its runtime is ready. Each
plugin's isolated development compose file also requires
`CORE_API_BASE_URL` pointing to the HTTPS Core origin for token introspection.
