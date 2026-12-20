# SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
# SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

# Plugin delegation and cross-server identity contract

## Status

**Contract defined; implementation is intentionally not enabled yet.** The current API-token middleware authenticates user bearer tokens. It does not authenticate a plugin server, enforce a plugin audience, or bind a token to a verified runtime. Do not pass an ordinary Core user/API token to plugin code and do not treat a plugin-supplied `X-Plugin-ID` header as proof of identity.

Plugin activation remains blocked until the runtime can provision and prove a distinct server identity and the complete delegation flow below is implemented and tested.

## Trust model

- Core is the sole authority for user authentication, Core-owned data, domain membership, permissions, delegation issuance, and revocation.
- Every plugin server is a separate security principal, even when two plugins run on the same host.
- A plugin server may run on another host, container, VM, or network. The protocol is identical.
- A plugin owns its database and may persist only its own data. Core user/domain IDs are opaque references; plugin code never connects to the Core database.
- A plugin cannot grant itself scopes, change the delegated subject, or infer Core roles from request fields.
- User-driven operations retain both identities in audit records: the Core user subject and the calling plugin principal.

## Required two-stage delegation

### 1. User creates a one-time plugin handoff

The browser authenticates to Core using the user's existing Core credential. Core checks the user's current authorization and the plugin's current runtime eligibility before creating a short-lived, single-use handoff code.

The handoff is bound server-side to:

- exact plugin identifier and verified runtime generation;
- Core user subject;
- optional Core domain/tenant context;
- server-approved scopes (the requested scopes are intersected with a plugin-specific allowlist and the user's effective permissions);
- intended plugin audience;
- expiry, unique identifier, and revocation state.

The browser receives only the opaque one-time handoff code. It must not receive a plugin database credential, supervisor credential, signing key, or unrestricted Core token. The code is delivered to the exact registered plugin endpoint over HTTPS and is never placed in a URL, referrer, analytics event, or log.

### 2. Plugin redeems the handoff as its own server identity

The plugin server redeems the one-time code directly with Core over TLS. Redemption requires proof of the plugin server identity provisioned by the trusted runtime supervisor (prefer mutual TLS with a per-plugin client certificate; a reviewed asymmetric request-signing protocol is an alternative).

Core atomically consumes the code and issues a short-lived opaque Core-API delegation token. The resulting token is bound to:

- the same Core user subject;
- the authenticated plugin server identity;
- audience `core-api`;
- the approved scope set;
- the optional domain/tenant context;
- runtime generation and credential version;
- expiry, unique token ID, and revocation state.

The plugin server uses this token only when calling Core REST APIs, and presents its plugin-server proof on every request. Core rejects a token if the authenticated server identity, plugin ID, audience, generation, or credential version does not match. A plugin ID supplied only in a header or JSON body is never sufficient.

This deliberately uses two credentials with different purposes: the browser handoff code is single-use and plugin-audience-bound; the redeemed token is Core-API-audience-bound and requires the plugin server's proof. Do not reuse the browser's original Core bearer token.

## Authorization on every Core request

Core must validate, in this order:

1. bearer token exists, is active, unexpired, and not revoked;
2. plugin server proof is valid and maps to the same registered plugin principal;
3. token audience is exactly `core-api`;
4. token's plugin ID, runtime generation, and credential version match the current trusted runtime identity;
5. requested API scope is present (wildcards are not allowed for plugin delegation);
6. user subject is still active and any required domain membership/permission is checked against current Core state;
7. the target controller/service applies its normal object-level authorization.

A delegated token is not a blanket authorization decision. Core rechecks current permissions and membership for every operation. If the user is disabled, the plugin runtime is disabled/replaced, credentials rotate, or the grant is revoked, requests fail closed.

## Scope policy

- Scopes are registered by Core per plugin and operation. Examples might include `edu.courses.read` or `edu.courses.write`; MoneyPlugin scopes must be separately defined and must not imply access to Core financial tables.
- The caller may request a subset only. Core computes the effective intersection of plugin allowlist, user permissions, domain permissions, and administrator policy.
- No `*` wildcard, generic admin scope, arbitrary scope strings, or cross-plugin scope reuse.
- Core REST controllers remain responsible for validating inputs and authorizing each object/action.
- Background jobs use a separate plugin service principal with service-only scopes. They do not impersonate a user and cannot use user-delegation tokens.

## Lifecycle and storage

- Handoff codes and delegation tokens are cryptographically random opaque values; store only a one-way hash.
- Handoff codes are single-use and consumed atomically to prevent replay.
- Use short lifetimes (handoff measured in minutes; API delegation measured in minutes, not days) and bounded refresh by a fresh Core authorization check.
- Revoke by token ID and plugin/user; invalidate all grants when a plugin is disabled, runtime generation changes, plugin code changes, plugin credentials rotate, or a user is disabled.
- Never log bearer values, handoff codes, client certificates' private keys, or signing secrets. Audit only identifiers, plugin, user, scopes, domain, request/action, result, and timestamps.
- Do not persist delegated bearer values in plugin databases, browser local storage, URLs, or long-lived caches.
- Enforce HTTPS for all browser-to-plugin and plugin-to-Core traffic. For cross-host plugin servers, server identity proof is mandatory; network location/IP allowlists alone are not identity.

## Runtime prerequisite and fail-closed behavior

The current supervisor is a protocol scaffold, not a verified remote plugin identity provider. Before enabling delegation issuance, the runtime work must provide:

- per-plugin server identity and key/certificate provisioning without exposing Core application secrets;
- authenticated registration of plugin ID, runtime generation, package digest, and credential version;
- rotation and revocation of the plugin server identity;
- TLS/mTLS termination and peer identity verification for remote plugin servers;
- health/verification lifecycle tied to the exact runtime generation;
- audit and integration tests for cross-plugin, cross-user, replay, expiry, revocation, stale-generation, and scope-escalation attempts.

Until those prerequisites and the Core endpoint/middleware implementation are complete, Core must not issue plugin handoff codes or delegated tokens. Existing ordinary user API tokens remain for trusted first-party clients only and must not be forwarded to plugin processes.

## Planned REST contract

The eventual versioned API is:

- `POST /api/v1/plugin-delegations` — authenticated user creates a one-time handoff for an installed, eligible plugin. Core derives effective scopes; the client cannot choose arbitrary privileges.
- `POST /api/v1/plugin-delegations/redeem` — plugin server proves its registered identity and atomically redeems the handoff.
- `POST /api/v1/plugin-delegations/revoke` — authenticated user or authorized administrator revokes a grant.
- Internal middleware validates plugin proof and Core-API delegation on every plugin-originated Core API request.

These endpoints are **not registered or available yet**. This document is the shared contract for Core, EduPlugin, MoneyPlugin, and future plugin servers; implementation must follow the runtime identity prerequisites above.
