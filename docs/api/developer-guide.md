# YVSOU CMS API v1 — Developer Guide

## Interactive API explorer

When the application is deployed, open:

- Swagger UI: `/api-docs/`
- OpenAPI document: `/api/v1/openapi.yaml`

Swagger UI is served as a static page and loads the OpenAPI 3.1 document from the running application. The explorer is intended for development and integration work. Do not enter production bearer tokens into a shared or untrusted browser.

## Base URL and version policy

The current API base path is `/api/v1`. Existing browser-facing web routes are separate. Non-breaking additions may be made within v1. Changes that remove fields, change meanings, tighten previously documented behavior, or alter authentication contracts should be introduced under a new version prefix rather than silently changing v1.

## Authentication

1. Register using `POST /api/v1/auth/register`, or authenticate an existing account with `POST /api/v1/auth/login`.
2. Keep the single returned primary token for the signed-in user and send it in the `Authorization: Bearer <token>` header for the interactive application.
3. Use this same token across all domains. Do not create or store a token per domain. The token contains API endpoint scopes, not domain IDs or domain grants.
4. The core checks the token scope and then evaluates the user's actual rights for the requested domain/resource on every protected operation. A user may have different rights in different domains while using the same token.
5. Secondary tokens are optional and intended only for separate integrations that need a narrower scope set. Only the primary login token carries `tokens.manage`; this scope cannot be delegated to secondary tokens.

Public content reads can be called without a token. If a bearer token is supplied to a public read endpoint, it must be valid and include that endpoint's read scope.

## Scope reference

| Scope | Permission |
|---|---|
| `users.read` / `users.write` | User profile and administrative user operations |
| `tokens.manage` | List, create, and revoke the current user's API tokens; reserved for login-issued primary credentials and not assignable to secondary tokens |
| `posts.read` / `posts.write` | Post reads and writes |
| `comments.read` / `comments.write` | Comment reads and writes |
| `domains.read` / `domains.write` | Domain reads and writes |
| `domains.permissions` | Domain user/group grants |
| `domains.members` | Domain membership and membership administration |
| `files.read` / `files.write` | Private file listing/download and upload/delete |
| `bookings.read` / `bookings.write` | Booking list/download and file-request/upload operations |
| `messages.read` / `messages.write` | Direct messages and unread direct-message notifications |
| `search.read` | Published-content search |

A scope is necessary but not sufficient: resource ownership, administrator status, domain membership, and CMS content rights are still enforced by the API.

## Request examples

Create a scoped token:

```http
POST /api/v1/tokens
Authorization: Bearer YOUR_LOGIN_TOKEN
Content-Type: application/json

{
  "name": "integration-readonly",
  "scopes": ["posts.read", "search.read"],
  "expires_in_days": 30
}
```

List published posts:

```http
GET /api/v1/posts?per_page=20
Authorization: Bearer YOUR_SCOPED_TOKEN
Accept: application/json
```

Create a post:

```http
POST /api/v1/posts
Authorization: Bearer YOUR_WRITE_TOKEN
Content-Type: application/json

{
  "groupid": "1",
  "post_title": "API-created article",
  "post_content": "Article body"
}
```

## Booking workflow\n\n- `GET /api/v1/bookings` lists only bookings where the authenticated user is the requester or the post owner. Storage paths are never returned.\n- `POST /api/v1/posts/{post}/bookings` requests a file from the owner of a readable, published post.\n- `POST /api/v1/bookings/{booking}/upload` lets the post owner upload the requested file (multipart field `file`).\n- `GET /api/v1/bookings/{booking}/download` streams the relayed file only to the requester or post owner.\n\nThe upload allowlist and 20 MiB size limit match the existing web workflow. Booking endpoints require purpose-specific `bookings.read` and/or `bookings.write` scopes in addition to the existing participant and post-visibility checks.\n\n## Domain trash lifecycle

- `GET /api/v1/domains/trash` lists trashed domains owned by the caller; administrators can list all trashed domains. Requires `domains.write`.
- `DELETE /api/v1/domains/{id}` moves only the selected domain to trash. Child domains retain their existing state.
- `POST /api/v1/domains/{id}/restore` restores only the selected domain. Child domains retain their existing state.
- `DELETE /api/v1/domains/{id}/permanent` permanently deletes the selected trashed domain and its complete descendant subtree.

Permanent deletion is permitted only to the domain owner or an administrator, and only after every descendant has independently been moved to trash. Missing descendant records also block deletion. The backend validates the complete subtree before cleanup and performs deletion transactionally; the API never attempts to cascade-trash children automatically.

## Error handling

Treat HTTP status as authoritative. Common statuses are 401 (missing/invalid token), 403 (scope or resource permission denied), 404 (missing or intentionally hidden resource), 422 (validation failure), and 429 (rate limit). Do not assume that a 404 proves a private resource does not exist.

## Data visibility and privacy

- Public post/comment/search responses are filtered through published/approved state and CMS rights.
- Hidden/private domains and their content are not globally enumerable.
- File operations are private and owner-scoped.
- Direct messages are visible only to their participants and authorized administrators.
- The current v1 API does not expose domain-wide broadcast messaging or broadcast read receipts.

## Testing locally

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan test tests/Unit/Api tests/Feature/Api
php artisan route:list --path=api/v1
```

Use a disposable test database for feature/integration tests. Never point automated test migrations at production data.

## Request IDs and audit records

Every API v1 response, including framework-rendered error responses, includes an `X-Request-Id` header. Provide this value when reporting an API issue. The server records request metadata for operational auditing; it intentionally does not record request bodies, bearer credentials, or query strings. Administrators can review records through `GET /api/v1/admin/api-usage` using their primary login token. The endpoint is administrator-only even when the caller has the `tokens.manage` scope.
