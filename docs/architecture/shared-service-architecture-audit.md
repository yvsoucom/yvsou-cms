# Shared Service Architecture Audit

- SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
- SPDX-FileContributor: Lican Huang
- SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

## Scope

Initial source-level audit of the `dev-4` branch, focused on the Laravel Web GUI and versioned REST API. Reviewed route registration, shared domain/rights/post services, API controllers, Web post/domain/group/booking controllers, and the existing post-association service.

This is a static source audit. Runtime tests, database-matrix tests, browser workflows, and a complete controller-by-controller review remain separate validation tasks.

## Target architecture

- Web and API controllers are transport adapters only.
- Shared application services own business workflows and invariants.
- Shared authorization services/policies own domain, post, membership, and file access decisions.
- Form Requests or reusable validators own input validation.
- Blade views and API Resources own presentation/serialization.
- Services return domain objects/results and raise domain/application exceptions; they do not return redirects, JSON responses, or HTTP response objects.

## Authorization trust boundary (mandatory for every client)

1. **The backend is the sole authorization authority.** Vue/SPA, Blade/Web, mobile, and external API clients are untrusted transports. Client-side checks may hide or disable controls for usability, but they never grant access.
2. **Capabilities are presentation hints.** Values such as `can_view`, `can_edit`, `can_comment`, `can_delete`, and domain capabilities may be returned by the backend to render UI. They are advisory snapshots, not credentials or authorization proofs. The server must ignore any client-submitted capability values.
3. **Token scopes and content rights are separate.** API scopes authorize use of endpoint categories only. They do not grant access to a particular post, domain, file, booking, comment, or message.
4. **Authorize the actual target and its relationships.** Every read or mutation must resolve the target from trusted persistence and check the authenticated actor against the target's current owner, membership, grants, parent post/domain, association, and lifecycle state as applicable. Never trust a client-supplied owner ID, domain ID, post ID, association ID, or capability flag in isolation.
5. **Re-authorize at mutation time.** A prior list/detail/capability response is not reusable authorization. Recheck inside the mutation service; when concurrent lifecycle changes matter, perform the check in the same transaction and lock order as the mutation.
6. **Share policy across transports.** Web and API controllers must delegate to the same application/access services. Controllers adapt HTTP input/output only and must not implement their own interpretation of rights.
7. **Fail closed.** Missing, stale, inconsistent, or unverifiable relationship data must not fall back to permissive access. Hidden resources should retain the established non-disclosure response behavior.

### Capability response convention

When a resource response includes capabilities, use stable boolean fields named for the operation (for example, `can_view`, `can_edit`, `can_comment`, `can_delete`). Include only capabilities meaningful for that resource. Compute them on the server using the same access services that protect the corresponding operations. Do not treat the presence or value of a capability field as a substitute for checking authorization again when an operation is invoked.

## Findings

### High priority

1. **API-specific domain/post authorization duplicates shared rules.**
   - `app/Services/ApiPostAccessService.php` repeats hidden-domain membership/grant/owner checks and active-domain checks already represented in `RightsService`, `DomainService`, and user permission methods.
   - `RightsService::checkFileAccess()` and `ApiPostAccessService::canRead()` independently compose post/domain visibility and rights.
   - Risk: Web and API access decisions can drift as rules evolve.
   - Action: define one shared domain/post access service and make both interfaces delegate to it. Preserve the rule that `WRITEDIR` authorizes writing files/posts inside a domain, not changing domain metadata; domain metadata management remains owner/admin-authorized.

2. **Booking workflows are duplicated in transport controllers.**
   - `app/Http/Controllers/Post/BookingController.php` and `app/Http/Controllers/Api/V1/BookingController.php` independently implement request creation, provider upload, participant download, active-domain checks, and safe storage-path validation.
   - Risk: lifecycle, authorization, file cleanup, and status-transition behavior can diverge.
   - Action: extract a shared `BookingService`; keep response formatting and download response construction in the respective controllers.

3. **Post business workflows are split between Web and API controllers.**
   - API `PostController` directly creates posts and domain associations in a transaction, sanitizes content, updates posts, and implements its own management authorization.
   - Web `PostController` contains post lifecycle operations (trash/restore/permanent deletion, audit status changes, revision restore) and authorization helpers.
   - Existing `PostDomainAssociationService` is a positive example: Web move/copy actions already reuse it.
   - Risk: API and Web post lifecycle semantics may diverge.
   - Action: expand shared post application services for create/update/trash/restore/delete/revision operations; keep interface-specific redirects and JSON resources in controllers.

### Medium priority

4. **Domain API controller contains query, visibility, translation, and mutation orchestration.**
   - API `DomainController` directly queries domain, dictionary, translation, membership/grant data and calls `DomainService` for only part of its workflow.
   - The current-user-permissions endpoint separately reconstructs domain visibility and effective-right output.
   - Action: centralize domain visibility/effective capability calculation and domain use cases; preserve API response shapes.

5. **Membership and permission controllers directly mutate persistence models.**
   - API membership and permission endpoints perform membership/grant queries and mutations in controllers; Web `GroupController` also performs membership approval and messaging transactions directly.
   - Action: introduce shared membership and domain-grant services used by both interfaces.

6. **File API controller owns storage and attachment metadata workflow.**
   - Upload, metadata creation/rollback cleanup, ownership checks, download, and deletion are implemented directly in the API controller. Existing `RightsService` also owns protected attachment access checks.
   - Action: extract a shared file/attachment service and keep transport-specific upload validation and response formatting in controllers.

7. **Search/read endpoints repeat post visibility filtering.**
   - API Post, Comment, and Search controllers each load records and filter through `ApiPostAccessService`.
   - Action: provide reusable authorized query/read operations to avoid per-record query patterns and keep visibility semantics consistent.

### Existing good foundations

- `DomainService`, `RightsService`, `PostService`, and `PostDomainAssociationService` already provide reusable service-layer code.
- `ApiPostAccessService` shows an attempt to isolate API access rules, although its scope and implementation currently overlap with shared services.
- API Form Requests and `ApiResponse` provide useful transport-layer boundaries.
- Versioned routes are grouped in `routes/api_v1.php`; Web routes are split into feature-specific route files.

## Refactoring rules

1. Do not put business logic in Web or API controllers.
2. Do not let application services return Laravel redirects, JSON responses, or view responses.
3. Keep API scopes/token authentication separate from domain-level authorization. A token scope grants API capability, not domain access by itself.
4. Use the authenticated actor explicitly where practical; do not make core use cases depend unnecessarily on global request state.
5. Reuse the same domain/post/file/membership rules across Web and API.
6. Preserve route names, HTTP methods, status codes, API payload contracts, and existing permission semantics unless a separately reviewed bug fix requires a documented change.
7. Add service unit/feature tests and interface contract tests before removing old implementations.
8. Keep database-specific behavior portable across SQLite, MySQL, and PostgreSQL; avoid relying on unsupported query-builder extensions in shared services.

## Recommended implementation sequence

1. Shared domain visibility and authorization service; adapt `RightsService` and `ApiPostAccessService`.
2. Shared booking workflow service; adapt both booking controllers.
3. Shared post workflow service; migrate API post writes and Web lifecycle operations.
4. Shared membership and grant services; adapt API and Web group workflows.
5. Shared attachment/file service; adapt API and protected-file workflows.
6. Shared read/query services for domains, posts, comments, and search.
7. Remove obsolete duplicate methods only after regression tests pass.

## Validation checklist

- Existing API routes and OpenAPI contract remain unchanged.
- Web route names and redirect behavior remain unchanged.
- API token scopes remain distinct from domain rights.
- Owner/admin-only domain metadata changes remain protected.
- `WRITEDIR` permits file/post writes but not domain metadata updates.
- Hidden-domain visibility, active ancestor checks, trash state, membership, grants, authorship, and admin overrides behave consistently.
- Booking participants, state transitions, path validation, and upload cleanup remain secure.
- Tests run on SQLite first; MySQL and PostgreSQL CI remain required before release.
- Browser-level Web GUI smoke tests cover the primary workflows.

## Files inspected in this initial pass

- `routes/web.php`, `routes/api_v1.php`, `routes/booking.php`
- `app/Services/DomainService.php`, `RightsService.php`, `PostService.php`, `ApiPostAccessService.php`, `PostDomainAssociationService.php`
- API V1 Domain, Post, Comment, Search, File, Booking, Membership, Permission, and Current User Permissions controllers
- Web DomainView, Post, Group, and Booking controllers


## Implementation progress — 18 December 2026

### Completed: shared booking workflow extraction

Added `app/Services/BookingService.php` and adapted both:
- `app/Http/Controllers/Post/BookingController.php` (Web-facing booking endpoints)
- `app/Http/Controllers/Api/V1/BookingController.php` (REST API booking endpoints)

The service now owns:
- Request creation checks and booking persistence.
- Provider-only upload authorization and booking-state transition.
- Transactional state update and deletion of the newly stored file when persistence fails.
- Participant-only download authorization.
- Active post-domain association checks.
- Booking file-path confinement validation.
- A shared booking payload representation.

Controllers retain request validation, API error-envelope handling, JSON response formatting, and storage download response construction.

The existing booking workflow feature tests cover the Web endpoints, and `tests/Feature/Api/BookingApiIntegrationTest.php` already covers the REST API booking contract. Both suites should be rerun against the shared-service commits.

### Important transitional note

This was the initial transitional state immediately after extracting `BookingService`. It has since been superseded: `BookingService` now depends on `PostAccessService` and passes the requester explicitly. `ApiPostAccessService` remains only as a compatibility adapter, not as a `BookingService` dependency.

### Verification status

- GitHub commit created for the shared service: `44567cb5cc8c463c1d7f0ca5afbdfebb0b088bfb`.
- Web controller refactor: `d22e43c3114fbc5b6164aa510ccc05ba392a94bc`.
- API controller refactor: `af667da06692be0c25c0992b3050933086177118`.
- SPDX Header Compliance Check passed for the API controller commit.
- Application test suite was still running when this audit entry was written; no test-pass claim is made here.


### Incremental authorization extraction — 18 December 2026

Added `PostAccessService` with explicit actor parameters for domain write, post read, and comment write decisions. It is transport-neutral at the application-service boundary and no longer reads the current authenticated actor for these decisions. The API Post, Comment, and Search controllers now pass their authenticated actor explicitly. `BookingService` also uses the new service directly with its requester argument.

The API-specific `ApiPostAccessService` was removed after verifying that no production controller or application service still referenced it. The legacy `RightsService` remains as a compatibility facade for Web response behavior and attachment-specific operations; its core post/domain decisions now delegate to `PostAccessService`.

Regression coverage was added for explicit-actor access to a private-domain post without setting the global auth guard, guest denial, and the `WRITEDIR` decision. Existing API visibility coverage exercises membership, direct/group grants, owner/author/admin access, and trashed-path denial. The complete CI matrix for the new commits remains pending.


### Shared authorization migration progress — 18 December 2026

The next authorization phase extends `PostAccessService` with exact post/domain checks (`canReadInDomain`, `canCommentInDomain`) and reusable domain capability checks (`canAccessDomainRight`). The legacy `RightsService` methods `checkFileAccess`, `checkCommentRightPermission`, and `checkRightPermission` now delegate their decisions to this shared service. The service validates active associations and complete active domain paths before evaluating permissions; comment permission must apply to the same association the actor can read.

The Web `SearchService` and `User` model authorization helpers now call `PostAccessService` directly with an explicit actor. API Post, Comment, and Search controllers already use it, as does `BookingService`. `RightsService` remains as a compatibility facade for Web response behavior and a few legacy helper methods. The API-specific `ApiPostAccessService` has been removed after its final test and production call sites were migrated.

The regression test now also asserts the intended distinction: a member with `WRITEDIR` can write within a domain but cannot update domain metadata through `canUpdateDomainRights`. API comment mass-assignment tests now mock the shared service used by the controllers. Full CI validation is pending.


### Protected attachment authorization extraction — 18 December 2026

Added `AttachmentAccessService` to centralize registered attachment ownership lookup and protected-file authorization. It resolves ownership by the exact stored path (not basename), rejects unknown metadata records and unsafe paths, and permits sharing only through the exact active post/domain association. The uploader shortcut is evaluated only after any supplied post/domain context has passed the active-association and active-ancestor checks.

`ProtectedFileController` now calls the shared service with the actor explicitly. The Web Post controller uses it for attachment-owner lookup. The old `RightsService` methods remain as compatibility wrappers, while its duplicated attachment authorization implementation has been removed. Existing `ProtectedFileAccessSecurityTest` exercises the protected download route for unregistered files, exact-path collisions, unrelated domains, active sharing, trashed associations, and uploader access under trashed-domain conditions.

The application and SPDX workflows for the current batch are still pending; no test-pass claim is made.


### Web response separation — 18 December 2026

Moved the Web post-view access response handling out of `RightsService`. `PostController` now asks `PostAccessService::canReadInDomain()` for the authorization decision and retains the existing transport behavior: guests are redirected to login with the original URL, while authenticated visitors receive the 403 response containing the group-join link. The legacy `RightsService::fileAccess()` response-producing method has been removed. This keeps redirects and HTTP responses in the Web controller rather than in a shared authorization service.


### CI failure diagnosis and regression fixture correction — 18 December 2026

The failed application workflow for commit `829f7630` was traced to a duplicate `PostAccessService` import in `PostVisibilityIntegrationTest.php`; the duplicate import has been removed. The browser workflow had 32 passing tests and one failure: the directory-writer journey signed in a newly registered user who had not been seeded as a domain member. The browser fixture now signs in the seeded member and grants that member the intended directory-write bit, so the test exercises a real writer rather than relying on an unconfigured account. The Web private-domain access test now also checks that the authenticated denial response retains its group-join link. A fresh workflow run is required to validate these corrections.


### RightsService compatibility-facade reduction — 18 December 2026

Migrated the remaining application call sites in `PostService`, `PagelineService`, and `DomainViewController` to call `PostAccessService` directly with an explicit actor. The domain-view controller now resolves the owner from `DomainManager` rather than asking the legacy rights service. Removed unused `RightsService` imports from Web controllers.

Reduced `RightsService` to a narrow compatibility adapter: legacy permission-bit parsing plus wrappers for domain-right, exact post/comment access, and protected-attachment access. Removed its duplicated owner/group/grant/file permission evaluators and unused unread-subscription logic. New application code should use `PostAccessService` and `AttachmentAccessService` directly.


### Shared domain membership workflows — 18 December 2026

Added `DomainMembershipService` as the shared owner of membership status lookup, join requests, leaving, pending-request approval, and manager removal. The service accepts explicit user/domain identifiers, validates active domain records and paths, serializes state transitions in transactions, and protects blocked memberships from self-removal. Web and API controllers now map the service outcomes to their respective redirect/JSON contracts. Legacy `DomainName::joinGroup()`, `quitGroup()`, and `approveGroup()` entry points delegate to the service rather than implementing separate transitions.


### Shared domain membership service — 18 December 2026

Added `DomainMembershipService` for membership status, join, leave, pending approval, and manager removal. Web and API controllers now share the same state-transition rules while retaining transport-specific responses. The service takes explicit actors, verifies active domain paths, uses transactional row locks for membership transitions, preserves pending/active/blocked states, and prevents self-removal of blocked memberships. Legacy `DomainName` mutation methods delegate to the service. The domain workspace now receives the shared membership-status result from `DomainViewController`; the Blade template no longer queries `DomainName` directly.


### Shared domain administration and grant workflows — 18 December 2026

Added `DomainAdministrationService` as the single owner/admin authority check used by API membership administration and grant administration. Added `DomainGrantService` for grant listing, creation, and deletion. It accepts the actor explicitly, validates active domain paths, serializes grant creation with a parent-domain row lock, checks group-grant targets, and scopes deletion to the requested domain and grant type. API controllers now map service outcomes to the established JSON response contract rather than querying or mutating grant models directly.


### Domain administration and grant service extraction — 18 December 2026

Added `DomainAdministrationService` as the shared owner/admin authority check. It is now used by API membership administration, API domain-grant administration, and the Web `EnsureGroupManager` middleware. The check preserves the configured `ConstantService::$adminHasAllRights` behavior: admins bypass ownership only when that setting is enabled; otherwise the domain owner remains the authorized manager.

Added `DomainGrantService` for listing, creating, and deleting user/group grants. It accepts the actor explicitly, verifies active domain paths, serializes grant creation with a parent-domain row lock, validates active group-grant targets, and scopes deletion by both domain and grant type. The API controller now maps service outcomes to its existing JSON response contract.


### Shared domain visibility, capability, and membership queries — 18 December 2026

Added `DomainAccessService` as the read-side counterpart to the existing domain administration, membership, grant, and post-access services. It centralizes active-domain lookup, private-domain visibility, and the effective capability payload returned to API clients. Capability flags for domain metadata, membership, and permission management now use the same owner/admin rule as write-side authorization; administrator bypass respects `ConstantService::$adminHasAllRights`.

The API domain detail endpoint and current-user permissions endpoint now share these visibility rules. Domain listing also applies the shared visibility decision and includes domains visible through group grants. Membership and pending-request lists have moved into `DomainMembershipService`, with explicit actor checks and active-domain validation. This leaves response formatting and HTTP status mapping in the API controller.

## Authorization audit follow-up (2026-12-19)

- The current API permission endpoint returns domain capability flags, and the API documentation already states that protected operations are checked again by the core. The trust-boundary rules above now make this a project-wide requirement for all clients and all resource types; the convention is a target, not a claim that capability fields have been implemented on every endpoint.
- **Attachment relationship verification — resolved in `43fada3` (2026-12-19).** `AttachmentAccessService::canAccess()` now requires an exact match between the requested registered storage path and a `src` or `href` reference in the supplied post before granting access through that post/domain context. The normalizer supports the established `uploads/...` and `protected/uploads/...` forms, same-site absolute URLs, and URL-encoded paths; it rejects foreign hosts and traversal segments. The check runs before the uploader shortcut when post context is supplied, while direct uploader downloads without post context remain supported. The legacy Web rendering helper now reuses the same reference check. `domain_posts.local_file` is intentionally excluded because it stores a client-machine path, not a server attachment reference. Regression coverage verifies sharing through a real reference, denial after the reference is removed, and denial when an uploader supplies an unrelated post context.
- **Comment collection pagination remains page-inexact.** The API still paginates approved comments before applying post visibility, so a page can contain fewer than 20 visible comments and the paginator total can reflect comments on private posts. This is not an authorization bypass because each returned comment is filtered through the shared post ACL. The per-comment parent-post lookup has been removed in the follow-up below; exact visible pagination and privacy-safe totals remain open pending a query-level ACL strategy and response-contract tests.

The comment collection pagination/query-efficiency finding remains open; the attachment finding above is resolved.


### Comment API parent-post query optimization — 2026-12-19

Added the DomainComment post relationship and eager-loaded only the parent-post fields required by authorization for the public comment list and detail endpoints. The collection now deduplicates parent posts and calls PostAccessService::filterReadablePosts() once for the page, then retains only comments whose parent post is readable. This removes the per-comment DomainPost::find() query and preserves the same shared ACL decision; it does not claim to eliminate all per-post authorization queries.

Added a feature regression test proving that the public collection returns an approved comment on a public post but does not return an approved comment belonging to a hidden private domain. Pagination still occurs before ACL filtering, so page underfill and the possibility that paginator totals reveal private-comment activity remain explicitly open. No response shape or pagination metadata contract was changed.



### Read-endpoint pagination and scaling follow-up — 2026-12-19

The same authorization-after-pagination pattern exists in the public post and search collections:

- API `PostController::index()` uses `simplePaginate(20)` and then filters the page with `PostAccessService::filterReadablePosts()`.
- API `SearchController::index()` uses `simplePaginate(per_page)` and then applies the same shared visibility filter.
- These endpoints do not expose a total count, so they avoid the comment endpoint's private-activity total-count issue. They can still return underfilled pages because inaccessible records consume slots before filtering.
- API `CommentController::index()` uses a length-aware paginator before visibility filtering. It has both the underfilled-page issue and a total that can count approved comments on posts the caller cannot read. The comment bodies themselves remain filtered and are not returned to unauthorized callers.

The API domain list has a different scaling concern: `DomainController::index()` fetches all candidate domain-manager rows, then checks active ancestor paths and shared visibility in application code before constructing a paginator. This preserves filtering before the reported total, but memory use and authorization-query volume grow with the number of candidate domains. It should be replaced with a bounded/batched read strategy only after preserving group-grant visibility, active-path semantics, and pagination totals in regression tests.

No pagination contract was changed in this audit pass. Follow-up work should establish one explicit collection contract (including whether totals are exposed), add deterministic secondary ordering for equal timestamps, and test page boundaries with mixed public/private records. A query-level ACL strategy must preserve the existing shared authorization semantics; simply removing post filtering is not acceptable.
