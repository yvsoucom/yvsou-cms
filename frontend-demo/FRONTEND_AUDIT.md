<!--
SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-FileContributor: Lican Huang
SPDX-License-Identifier: MIT
-->

# Vue frontend production implementation audit

Target branch: `dev-4`
Current source location: `frontend-demo/` (legacy directory name; rename only after all build, deployment, installer, CI, and documentation references have been audited)
Product target: a complete, production-capable Vue administration frontend.
Status: architecture and source audit in progress; existing Playwright domain-lifecycle coverage is present. Unit/component coverage, broad browser workflows, and production verification remain pending.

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

The current Vue source already has partial implementations for authentication, dashboard, domains, content, bookings, and users/rights. The API client currently exposes login/logout/current-user/permission reads; domain listing/creation/trash/restore/permanent-delete; post listing/search/create/update; user listing; booking listing/request/upload/download; and domain membership/grant operations.

This is partial coverage, not a claim that these modules are production complete. The following matrix defines the completion target:

| Module | Current source evidence | Production completion requirement |
|---|---|---|
| Authentication and session | Login, current-user, logout, bearer-token client | Secure session strategy, expiry/revocation handling, recovery/error states, tests |
| Dashboard | Overview page exists; metrics include hard-coded sample values | Real backend aggregates, role-aware widgets, loading/empty/error states |
| Domains | List/tree, create, trash, restore, permanent delete, membership/grants | Complete editing and lifecycle flows, pagination, filters, confirmation, rights-aware actions |
| Content | Post list/search/create/update | Complete editor, status/workflow, delete/restore where supported, categories/tags, pagination |
| Media and files | Booking attachment upload/download only | CMS media library, metadata, selection, upload validation, storage lifecycle and permissions |
| Bookings | List/request/upload/download | Full request lifecycle, pagination, filters, date range, status actions, export if supported |
| Users and groups | User list and domain membership/grant UI | User lifecycle, group management, invitations, role/scope administration, robust authorization UX |
| Rights and access | API scopes and effective domain permission reads; membership/grants | Complete administration of all supported rights, clear distinction between directory write and domain management |
| Settings | Settings page shell/placeholders | Persisted system/site/account settings according to enabled installation mode |
| Localization | Language selector shell | Persisted locale preferences and translated UI/messages |
| Search | Public post search and local UI filtering | Permission-aware administrative search and complete server-side filtering/pagination |
| Public website | Website preview shell | Functional public-site experience where included in deployment scope; otherwise documented integration boundary |
| Audit and operations | No complete Vue workflow verified | Audit log views, operational diagnostics and supported maintenance actions |

A visible control must either complete a real backend operation or be explicitly disabled with a truthful explanation. It must never simulate a successful save, export, invitation, or settings change.

## Findings and implementation backlog

### Critical product and security requirements

1. **Vue must be complete in headless mode.** The current implementation is only partial. Treat module parity and independent operation as release gates.
2. **Session security needs a production design.** The current API client stores a bearer token in localStorage, which is exposed to script execution in an XSS event. Prefer a same-origin backend-for-frontend/session using Secure, HttpOnly, SameSite cookies and CSRF protection where deployment permits. If bearer tokens remain necessary, define short lifetimes, narrow scopes, revocation, CSP, XSS controls, and a documented threat model.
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
- Booking listing now follows Laravel paginator pages (up to 100 records per request) instead of silently reading only the first page.
- Booking download errors now parse JSON error envelopes while preserving successful binary responses.

### Directory naming

The current folder name `frontend-demo/` is legacy naming and does not describe the intended product. Do not rename it until all references in root Vite configuration, package scripts, installer, CI workflows, deployment configuration, documentation, and contributor instructions have been found and updated together. The package name should likewise be changed as part of that coordinated cleanup.

## Implementation sequence

1. Establish production architecture, mode selection, session/security strategy, and API contract.
2. Add automated unit/component tests and verify the current production build.
3. Extract API client, session, permissions, routing, and shared UI infrastructure.
4. Complete domains, content, media, bookings, users/groups, rights, settings, localization, search, and audit modules against real backend contracts.
5. Complete headless installation and administration without Blade/Alpine; verify both mode has full Vue/Blade parity.
6. Complete public-site behavior for the selected deployment scope.
7. Add browser-level end-to-end coverage and responsive/accessibility checks.
8. Rename `frontend-demo/` to `frontend/` only after the repository-wide reference audit.
9. Gate release on clean builds, automated tests, browser tests, authorization tests, and all three installation-mode checks.

## Verification status

- Source inspection: partial; current Vue app, API client, stylesheet, package configuration, and selected Laravel API controllers/routes have been inspected.
- Responsive navigation fix: committed on `dev-4`.
- API response handling and booking pagination: committed on `dev-4`.
- Production build: not run in this GitHub source-editing session.
- Unit/component tests: not yet configured or run.
- Browser-level tests: configured in GitHub Actions; current execution status must be read from the workflow run, not inferred from the presence of the test file.
- Full module parity and headless-mode independence: not yet achieved or verified.
