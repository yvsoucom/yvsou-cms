SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

# Independent plugin REST integration

Plugins are independent applications with their own runtime, deployment,
configuration, data, frontend, and REST API. Each plugin process is owned and
operated by its own deployment environment. Core does not install, start,
stop, restart, supervise, or health-check plugin processes.

## Registration and access management

A plugin generates its own Ed25519 identity and submits a signed registration
request to Core. Core stores the pending registration in its protected,
file-backed registry. An administrator uses the four registration actions:

1. **Approve Registration** — records the approved identity and scopes; it
   does not enable API access.
2. **Enable Plugin** — grants the registered identity access to Core APIs
   within its approved scopes.
3. **Disable Plugin** — immediately blocks API access while preserving the
   registration and approved scopes.
4. **Revoke** — permanently invalidates the identity and its credentials.

These actions affect authorization only. They never signal or manage the
plugin process. A plugin may run locally or remotely; both are independent
applications from Core's perspective.

Plugin registration, replay protection, Core-issued plugin API bearer credentials,
and one-time user delegation tokens are stored in protected files, not in a
database or Laravel cache driver. Delegation tokens are atomically consumed
from the same protected credential ledger and bound to the plugin registration
generation.
The configured registration, nonce, and credential directories must remain
outside the public web root and accessible only to the dedicated Core OS
account. The file-backed authentication implementation currently supports
one Core host with all workers sharing the same local filesystem.

## API and shortcode delegation

Core-owned shortcodes and filters execute inside Core. Plugin-owned
namespaced shortcodes (for example, [eduplugin/course-list
category="math"]) are delegated over HTTPS to the independently running
plugin service. Core must authenticate the registered plugin identity,
check that it is currently enabled, and enforce the approved
shortcodes.render scope before delegating. Returned HTML is size-bounded
and sanitized before it is rendered.

Plugin filters follow the same independent-process boundary and require the
approved filters.apply scope. A disabled or revoked plugin cannot receive
new delegated calls. If a plugin endpoint cannot be reached, Core returns a
safe unavailable placeholder for its shortcode or preserves the original
filter value. This is ordinary request failure handling, not health monitoring.

A plugin publishes its namespace and HTTPS API endpoint as signed runtime
metadata using the shared SDK. Core stores this metadata with the registration;
it does not poll the endpoint. Core resolves shortcode routes only from an
enabled registration whose approved scopes include the requested operation.

For each request, Core sends a short-lived, one-time user delegation token to
the plugin. The plugin must call Core's plugin-specific introspection endpoint
using its own signed registration identity. Core checks that the caller is
enabled and owns the namespace, atomically consumes the delegation token, and
returns the user subject, audience, operation, exact resource, scopes, and expiry. The SDK exposes this
as introspectDelegation(). The plugin SDK verifies the returned audience, operation scope, exact shortcode/filter resource, and expiry before running a handler. Do not configure static plugin bearer secrets or treat
endpoint reachability as plugin activation.

The independent PHP HTTP runtimes now use the public SDK PluginApiKernel and
RegistrationClient for request dispatch and signed Core introspection. MoneyPlugin
currently exposes the read-only account-summary shortcode and account-count filter;
EduPlugin exposes the read-only course-list shortcode and course-count filter. Both
plugin CI workflows validate the runtime and build their standalone container images.
Core integration tests exercise the SDK kernel against real signed Core delegation.
A deployed-endpoint test through the Core HTTPS gateway is still required before
production plugin access is enabled.


## Shared Core business APIs: frontend and plugin modes

Core exposes one set of business API routes to Vue and independent plugins. The
route/controller and Core authorization policies are shared; authentication
selects one of two mutually exclusive modes:

- **Frontend mode:** Vue sends the user's normal Core access token as
  `Authorization: Bearer ...`.
- **Plugin mode:** the plugin sends its registered Ed25519-signed identity,
  its own short-lived plugin credential as the bearer token, and a separate
  Core-issued user proxy token in `X-User-Proxy-Token`.

Core never chooses a mode from a caller-supplied `mode` parameter. Signed
plugin identity headers select plugin mode; an incomplete or invalid plugin
identity is rejected without falling back to frontend authentication.

When Core dispatches a plugin shortcode/filter, it creates a random,
short-lived delegation session handle bound to that plugin registration,
credential generation, and the authenticated Core user. The handle is
delivered only to the plugin runtime for that dispatch. It is not a business
API bearer token and cannot directly access Core APIs.

For each subsequent Core business API operation, the plugin SDK uses the
session handle to request a new token from
`POST /api/v1/plugins/{plugin}/delegation-sessions/token`. The request is
signed by the plugin's registered Ed25519 identity and names one approved
Core API scope plus the exact method/path resource (for example,
`posts.read` and `api:GET:/api/v1/posts`). Core rechecks current plugin
enablement, approved scope, credential generation, the user's current Core
policy for the requested resource, and session expiry before issuing a
60-second, single-use user proxy token.

The plugin then calls the same business API route as Vue, using its plugin
credential in the Authorization bearer header and the one-time token in
`X-User-Proxy-Token`. Core atomically consumes the proxy token, verifies the
signed plugin identity and plugin credential, checks exact method/path binding,
and attaches the delegated user context. Existing route scope middleware and
controller policies still run as the authenticated user. Vue continues to use
its ordinary user bearer token and never receives plugin credentials or
delegation session handles.

A session handle can mint multiple tokens only during its short lifetime; each
token is fresh, single-use, and bound to one operation/resource. A token cannot
be reused by another user, plugin, route, or HTTP method. Plugin registration
must explicitly request each Core API scope and an administrator must approve
it. Missing Core policies fail closed. Session and token records remain in the
protected file-backed store; no database or cache is used for this security
state.

## Optional ZIP source scan

Administrators may upload a ZIP for optional static inspection. Core reads
archive entries without extracting them to disk, validates path and size
limits, checks the root manifest, computes a SHA-256 digest, and reports
simple suspicious-function heuristics. It does not install, stage, execute,
or activate the package. Heuristic results are not a malware verdict or
security certification; use a dedicated sandbox and dependency scanner for
production review.
