<!--
SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-FileContributor: Lican Huang
SPDX-License-Identifier: MIT
-->

# Vue frontend production implementation audit

Target branch: `dev-4`
Current source location: `frontend-demo/` (legacy directory name; rename only after all build, deployment, installer, CI, and documentation references have been audited)
Product target: a complete, production-capable Vue administration frontend.
Status: active implementation. Dedicated API unit tests and Playwright browser tests are configured. The build and API unit tests have passed on multiple recent commits; the latest SMTP and localized-page settings implementation is awaiting the consolidated Laravel, Vue, and browser workflow results.

## Product requirement and operating modes

Vue is a first-class CMS frontend, not a demo and not an optional showcase. The CMS must support these operating modes:

| Mode | Administration frontend | Public website |
|---|---|---|
| Web | Complete Laravel Blade/Alpine administration | Laravel/Blade website |
| Headless | Complete Vue administration; no Blade administration dependency | Vue website or an independently developed client |
| Both | Complete Vue and Blade administration over the same Laravel backend | Laravel/Blade website and/or a separately deployed client |

All three modes use the same Laravel services, authorization rules, validation, lifecycle rules, and database. Vue is a full client of the Laravel API; it must not reimplement business rules. Laravel remains the authority for authentication, authorization, validation, and persistence. Frontend permission data is only a presentation hint; every protected operation must be authorized again by the backend.

The headless installer and operational workflow must not require Blade/Alpine to configure or administer the CMS. In both mode, neither administration frontend may have privileged business logic unavailable to the other.

## Current source-level coverage

The current Vue source has partial implementations for authentication, dashboard, domains, content, media, bookings, messages/notifications, comment moderation, users/rights, API tokens, audit usage, SMTP settings, and localized public-page content. It remains incomplete overall; backend parity and production verification are still release gates.

This is partial coverage, not a claim that these modules are production complete. The following matrix defines the completion target:

| Module | Current source evidence | Production completion requirement |
|---|---|---|
| Authentication and session | Login, current-user, logout, bearer-token client | Secure session strategy, expiry/revocation handling, recovery/error states, tests |
| Dashboard | Overview page exists; metrics include hard-coded sample values | Real backend aggregates, role-aware widgets, loading/empty/error states |
| Domains | List/tree, create, trash, restore, permanent delete, membership/grants | Complete editing and lifecycle flows, pagination, filters, confirmation, rights-aware actions |
| Content | Post list/search/create/update | Complete editor, status/workflow, delete/restore where supported, categories/tags, pagination |
| Media and files | Media library with list/upload/download/delete; booking attachments | Complete metadata, selection, upload validation, storage lifecycle and permissions |
| Bookings | List/request/upload/download | Full request lifecycle, pagination, filters, date range, status actions, export if supported |
| Users and groups | User list and domain membership/grant UI | User lifecycle, group management, invitations, role/scope administration, robust authorization UX |
| Rights and access | API scopes and effective domain permission reads; membership/grants | Complete administration of all supported rights, clear distinction between directory write and domain management |
| Settings | API token management, API usage audit, SMTP settings, localized About/Contact/Terms/Privacy page content | Persisted remaining system/site/account settings according to enabled installation mode |
| Localization | Language selector shell | Persisted locale preferences and translated UI/messages |
| Search | Public post search and local UI filtering | Permission-aware administrative search and complete server-side filtering/pagination |
| Public website | Website preview shell | Functional public-site experience where included in deployment scope; otherwise documented integration boundary |
| Audit and operations | No complete Vue workflow verified | Audit log views, operational diagnostics and supported maintenance actions |

A visible control must either complete a real backend operation or be explicitly disabled with a truthful explanation. It must never simulate a successful save, export, invitation, or settings change.

## Findings and implementation backlog

### Critical product and security requirements

1. **Vue must be complete in headless mode.** The current implementation is only partial. Treat module parity and independent operation as release gates.
2. **Session security needs a production design.** The current API client stores a bearer token in sessionStorage rather than persistent localStorage. This limits persistence but remains accessible to script execution in an XSS event. A same-origin backend-for-frontend/session using Secure, HttpOnly, SameSite cookies and CSRF protection remains the preferred production target; otherwise define short lifetimes, narrow scopes, revocation, CSP, XSS controls, and a documented threat model.
3. **Remove hard-coded operational metrics.** Overview figures must come from authorized backend aggregates or be omitted. Sample fixtures must be isolated from production mode and clearly labelled.
4. **No placeholder actions in production.** Settings, invitations, export, date filters, help, notifications, and website preview need real implementations or must be disabled and identified as unsupported.
5. **Backend authorization is authoritative.** Vue may hide unavailable actions using `/auth/permissions`, but Laravel must authorize every request. Preserve the rule that directory write access does not imply permission to modify domain metadata; domain management remains creator/authorized-manager controlled.

### High-priority engineering work

6. The main `src/App.vue` is oversized and combines routing, page rendering, API orchestration, authentication, permissions, memberships, grants, bookings, and modal state. Extract route-level views, reusable components, and focused composables.
7. Add route/deep-link support so refresh and browser back/forward navigation preserve the selected page and selected resource safely.
8. Add unit/component tests for API envelopes, HTTP 204 responses, binary downloads, expired sessions, permission visibility, domain trees, trash/restore, editor flows, and booking lifecycle.
9. Add browser-level end-to-end tests for web/headless/both integration, sign-in/out, restricted scopes, domain authorization, content editing, upload/download, and responsive navigation.
10. Distinguish empty results from failed permission, membership, or grant requests. Do not swallow errors and silently display empty lists.
11. Add explicit loading, empty, stale-data, retry, validation, and destructive-action confirmation states.
12. Add accessibility support: semantic labels, keyboard navigation, modal focus management, Escape-to-close, contrast, and reduced-motion support.
13. Split the monolithic stylesheet into tokens, base, layout, component, and responsive layers; retain the current design language.
14. Avoid requiring a third-party font CDN for core functionality; provide local/system fallbacks.
15. Verify all API response forms, including paginated envelopes, empty success responses, binary downloads, and JSON error payloads.
16. Audit all frontend API calls against Laravel routes, policies, services, and feature tests. Add missing backend endpoints/services only where the CMS contract requires them; do not invent frontend-only business rules.
17. Add server-side pagination/filtering for large collections. The Vue client must not silently show only the first page of a paginated resource.

### Completed changes recorded on dev-4

- Responsive navigation was adjusted so all workspace destinations remain reachable on narrow screens.
- API request handling now accepts HTTP 204 success responses and handles JSON envelopes without assuming every successful response has a JSON body.
- Booking, user, file, and domain membership/grant collections now follow Laravel paginator pages rather than silently reading only the first page.
- Booking and general file downloads preserve binary responses and parse JSON error envelopes on failure.
- Local fixture data is disabled by default and is enabled only through the explicit `VITE_ENABLE_DEMO_FIXTURES=true` development setting. Failed or missing API configuration no longer silently displays sample CMS records.
- Dashboard sample metrics are limited to explicit local preview mode; booking summary counts are derived from the loaded booking collection.
- Incomplete export, date-filter, invitation, and system-settings controls are visibly disabled rather than implying a successful operation.
- Domain membership and permission-grant loading errors are now surfaced instead of being swallowed as empty results.
- Vue user administration now includes API-backed create, edit, and delete operations, subject to the `users.write` scope and Laravel authorization.
- A first-party Media Library page now supports listing, upload, download, and deletion through the existing `files.*` API scopes.
- API token management now supports listing, issuing narrowly scoped tokens, one-time token display/copy, and revocation through `tokens.manage`.
- Vitest API unit tests cover multi-page booking retrieval, HTTP 204 responses, and non-JSON HTTP errors.
- Existing Playwright domain lifecycle tests remain; user CRUD and media workflows have additional browser coverage.
- Vue Router now provides direct workspace URLs and browser back/forward navigation; Playwright coverage was added.
- The monolithic workspace is beginning to be decomposed into reusable `MediaLibrary`, `MessagesCenter`, `UserManagement`, and `CommentsModeration` view components.
- Booking API actions now include requester cancellation and provider rejection, and the UI displays pending, relayed, cancelled, and rejected states distinctly.
- Post and search API responses now include active `domain_id` / `domain_ids` metadata; Vue post/search clients follow Laravel simple-paginator pages.
- A shared `PostApiResourceService` attaches active domain associations without per-post queries.
- A scoped comment moderation endpoint and Vue moderation queue have been added; OpenAPI documentation was updated.
- The Vue Vite build now writes its production bundle to Laravel's `public/admin-vue/`; the release-installer workflow builds this bundle before copying `public/` into both installer packages.
- The packaged frontend defaults to the same-origin `/api/v1` API and uses hash-based routing, so static Headless deployments do not require server-side SPA rewrite rules.
- The installer guide and CMS deployment-mode documentation now identify `/admin-vue/` as the Headless administration URL and describe Vue/Blade parity in Both mode.
- API usage audit logs are now visible to administrators through the existing scoped `/admin/api-usage` endpoint.
- The Messages/Notifications view now respects the distinction between `messages.read` and `messages.write`; read-only tokens cannot see mutation controls.
- The top-bar notification shortcut opens the Messages/Notifications view. Unimplemented help and UI-language controls are disabled rather than presented as working.
- Public website preview actions are explicitly disabled; the preview is not represented as a published website.
- Reusable view extraction now also covers `BookingManagement` and `ContentManagement`, in addition to media, messages, users, and comment moderation.
- The Settings/API access panel has been extracted into `src/components/SettingsManagement.vue`; API-token issuance/revocation and usage refresh remain parent-owned actions, while the component is presentation-only.
- SMTP settings now use a shared `MailSettingsService` from both Blade and API controllers. The `settings.manage` API scope is included in first-party login tokens; administrator-only GET/PUT endpoints never return the SMTP password, and blank passwords preserve the saved secret.
- Locale-specific About/Contact/Terms/Privacy content now uses a shared `CustomPageSettingsService` from both Blade and API controllers. Administrator-only GET/PUT endpoints validate content and preserve the supported-locale and path/symlink checks.
- Vue Settings now loads and saves SMTP and localized page content through the versioned API; the remaining workspace/global settings are still explicitly identified as incomplete.
- The domain hierarchy, lifecycle, membership, and grant interface has been extracted into `src/components/DomainManagement.vue`; all mutations remain parent-owned and call the existing Laravel-backed API/service actions. This preserves the domain permission boundary while reducing the main workspace component.
- Direct links to private Vue modules now pass through a router guard that checks the current Laravel API scopes (and administrator role for user administration) before rendering. Browser tests cover anonymous and insufficient-scope deep links; Laravel still re-authorizes every API request.
- The monolithic workspace stylesheet no longer imports Google Fonts at runtime; the frontend uses a system-font stack so core administration does not depend on a third-party font CDN.
- Workspace dialogs now expose dialog semantics, trap keyboard focus, restore focus after closing, and close with Escape. Browser coverage verifies the authentication dialog's keyboard behavior.
- The package and GitHub Actions workflow now expose/run separate unit, typecheck/build, and browser-test stages.

### Directory naming

The current folder name `frontend-demo/` is legacy naming and does not describe the intended product. Do not rename it until all references in root Vite configuration, package scripts, installer, CI workflows, deployment configuration, documentation, and contributor instructions have been found and updated together. The package name should likewise be changed as part of that coordinated cleanup.

## Backend API parity gaps blocking a complete Headless administration client

The Vue client must not call Blade routes as a substitute for a versioned headless contract. The following gaps were found in the current API route inventory and need backend implementation through shared services before the corresponding Vue modules can be considered complete:

1. **Groups:** group operations currently appear in the authenticated web route file (`routes/group.php`); no equivalent group-management resources are registered in `routes/api_v1.php`. Define API contracts for group discovery, membership, invitations, moderation, manager operations, and group messaging, reusing the existing domain/group services and enforcing per-operation authorization.
2. **System settings:** SMTP settings and localized About/Contact/Terms/Privacy page content now have shared services, `settings.manage` API endpoints, OpenAPI documentation, and Vue editors. Remaining workspace identity, registration, locale preferences, and other global configuration still need service/API parity.
3. **Comment moderation queue:** implemented in the current branch. A new `GET /comments/moderation` endpoint is scoped to `comments.write` and returns pending/rejected comments only for posts the actor can manage. The public `GET /comments` endpoint remains approved-only. The Vue moderation page uses this dedicated queue; retain backend authorization and browser regression tests.
4. **Audit/operations:** the current API route inventory does not expose a read interface for administrative audit history or a complete operational diagnostics surface. Identify the existing audit persistence and define least-privilege read endpoints where the CMS requires them.
5. **Taxonomy/content organization:** the current Vue client has no complete categories/tags/taxonomy workflow. Verify whether the core has reusable taxonomy models/services and expose those through API v1 before implementing the Vue screens.
6. **Plugin and updater administration:** plugin upload/toggle/delete and updater operations currently appear under admin web routes. Decide whether these operations are in the supported Headless administration scope; if so, expose tightly authorized API operations through shared services. Do not expose arbitrary filesystem operations.
7. **Public-site configuration and themes:** the Vue website preview is not a published-site implementation. Define whether themes, menus, navigation, templates, and site configuration belong to CMS core or to an independently deployed public frontend, then implement the matching integration contract.

These are backend parity tasks, not reasons to duplicate business logic in Vue. For every new API endpoint, add controller/service authorization tests and include the endpoint in the OpenAPI document.

## Implementation sequence

1. Establish production architecture, mode selection, session/security strategy, and API contract.
2. Add automated unit/component tests and verify the current production build.
3. Extract API client, session, permissions, routing, and shared UI infrastructure.
4. Complete existing API-backed modules (domains, content, media, bookings, users, messages, and tokens), including missing lifecycle actions and error states.
5. Implement the remaining backend API parity gaps above through shared Laravel services, then complete groups, taxonomy, remaining settings, audit, and operations in Vue.
6. Complete headless installation and administration without Blade/Alpine; verify both mode has full Vue/Blade parity.
7. Complete public-site behavior for the selected deployment scope.
8. Add browser-level end-to-end coverage and responsive/accessibility checks.
9. Rename `frontend-demo/` to `frontend/` only after the repository-wide reference audit.
10. Gate release on clean builds, automated tests, browser tests, authorization tests, and all three installation-mode checks.

## Verification status

- Source inspection: partial; current Vue app, API client, stylesheet, package configuration, and selected Laravel API controllers/routes have been inspected.
- Responsive navigation fix: committed on `dev-4`.
- API response handling and booking pagination: committed on `dev-4`.
- API pagination now handles both Laravel length-aware (`last_page`) and simple (`next_page_url`) paginator envelopes for domains, trashed domains, users, memberships, and grants. Regression tests cover the additional formats.
- Media and booking downloads now share the authenticated binary-download path, and the UI delays object-URL revocation briefly so browser download startup is not interrupted.
- Bearer tokens are now held in `sessionStorage` rather than persistent `localStorage`, and legacy persistent token keys are cleared on logout. This reduces persistence but does **not** prevent XSS access; a server-managed HttpOnly session/BFF remains a production security requirement.
- Additional Vitest coverage checks session-only token storage, simple-paginator domain retrieval, and multi-page user/trash retrieval.
- Production build, Vitest API unit tests, and the expanded Playwright suite passed in GitHub Actions on commit `a56ade1` (before the latest comment moderation additions).
- The Vue build, unit tests, and expanded browser suite passed on commit `7b8aa8c`; that run includes the packaged Vue output verification and user/media/booking/comment workflows. Subsequent content-view extraction and API usage refinements are undergoing a fresh run. The Laravel PHPUnit suite for the new comment moderation API is still pending a completed run.
- Release packaging now has an explicit archive-content check: both the Composer-on-server installer ZIP and the vendor-inclusive ZIP must contain `public/admin-vue/index.html` and compiled JavaScript/CSS assets.
- Installer translations now describe Headless as Vue administration through Core API v1, rather than REST API only. Web and Both labels distinguish the complete administration frontends.
- The root README now identifies Vue as the first-class Headless administration frontend rather than a prototype/demo. The current setup wizard remains a separate server-rendered bootstrap UI; a restricted Vue installer/bootstrap API and wizard are still planned.
- Browser tests currently mock API responses; they do not yet prove operation against a real installed CMS or full Headless/ Both installation workflows.
- Full module parity and headless-mode independence: not yet achieved or verified.
