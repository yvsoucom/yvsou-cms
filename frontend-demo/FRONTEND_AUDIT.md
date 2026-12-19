<!--
SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-FileContributor: Lican Huang
SPDX-License-Identifier: MIT
--->

# Vue frontend audit

Target branch: dev-4
Scope: frontend-demo/ and its Laravel API v1 integration
Status: Initial source audit; browser and production-build verification remain pending.

## Architecture

The Vue 3 + TypeScript + Vite application is isolated in frontend-demo/. It is independently licensed under MIT and currently runs in mock-data mode or connects to the Laravel API v1. The existing Blade/Alpine application and root Vite build remain separate.

- Vue owns presentation, navigation, local interaction state, and visibility hints.
- Laravel owns authentication, authorization, validation, lifecycle rules, booking rules, and persistence.
- API scopes and effective domain permissions are fetched from Laravel. The browser must never be treated as an authorization authority.
- No duplicate API or alternate business-rule implementation should be introduced in Vue.

## Findings

### High priority

1. Mobile navigation hid every inactive workspace destination. At widths up to 720px, the stylesheet hid .nav-item:not(.active), leaving users unable to navigate to other workspace sections. A narrow-screen override now keeps all navigation icons visible.
2. Live dashboard figures were hard-coded. The overview showed sample totals even when connected to a real API. These must be removed, explicitly marked as illustrative, or replaced with server-provided aggregates before the interface is described as production-ready.
3. Booking summary figures and several actions were placeholders. The booking page displayed fixed totals and offered nonfunctional export/date-filter actions. These must not be presented as live operational data.
4. The access-token storage model has an XSS exposure trade-off. The demo stores its bearer token in browser local storage. This is acceptable only as an explicit prototype limitation; a production deployment should consider a same-origin backend-for-frontend with Secure, HttpOnly, SameSite cookies, plus appropriate CSRF protection.

### Medium priority

5. The main Vue component is oversized. src/App.vue combines page rendering, navigation, API orchestration, authentication, domain permissions, membership, grants, bookings, and modal state. Split it into focused views/components and composables while preserving the API contract.
6. Frontend automated tests are not configured in the isolated app. The package currently exposes build/dev/preview scripts but no unit or component test script. Add tests for API envelope/error handling, expired-token behavior, permission-based visibility, domain-tree selection, and booking workflows.
7. Several visible controls are presentation-only. Workspace settings, invitations, export, date filters, help, notifications, and parts of the website preview currently show placeholder messages or have no persistence. Mark these as unavailable/preview-only until implemented.
8. The API client assumes every successful response is a JSON success envelope. Verify this against all API endpoints, especially downloads, empty responses, and delete operations. Normalize response parsing and error reporting consistently.
9. Booking pagination is incomplete. The Laravel booking endpoint returns a paginator, but the Vue listBookings client reads only its first page. Large booking histories will silently appear incomplete; follow last_page until all permitted records are loaded or implement explicit pagination in the UI.\n10. Permission-loading failures are often swallowed. Membership/grant reads use empty catch handlers. Preserve the page's usability, but surface a non-blocking error state so users can distinguish “no records” from “could not load records.”
11. The UI uses a single large stylesheet with compressed rules. Introduce design tokens and split base/layout/components/responsive styles without changing the current visual identity in one disruptive rewrite.

### Lower priority

12. Add route/deep-link support so refresh and browser back/forward navigation preserve the selected workspace page.
13. Improve semantic labels for icon-only navigation and controls, modal focus management, Escape-to-close behavior, and reduced-motion support.
14. Avoid relying on a third-party font CDN for the core visual identity; provide robust local/system font fallbacks.
15. Add explicit loading, empty, stale-data, and retry states for each API-backed view.

## Implementation order

1. Fix responsive navigation and ensure all live-vs-demo data is labelled truthfully.
2. Establish frontend unit/component tests and verify the isolated production build.
3. Extract API access and permission/loading logic into composables.
4. Split the monolithic app into Overview, Domains, Content, Bookings, Users/Rights, Settings, and Public Preview views.
5. Implement only controls backed by existing Laravel API contracts; clearly mark unsupported controls rather than simulating success.
6. Add browser-level tests for public browsing, sign-in/out, scope restrictions, domain rights, trash/restore, content editing, and booking upload/download.
7. Re-run accessibility, responsive, and cross-browser checks before considering Vue a production frontend.

## Verification status

- Source inspection: completed for the root package configuration, Vue package configuration, main Vue component, API client, stylesheet, root Vite entry, and API v1 routes.
- Mobile navigation fix: committed on dev-4.
- TypeScript/Vite build: not run in this source-only GitHub editing session.
- Browser-level interaction tests: not run.
- Backend authorization remains authoritative; frontend visibility checks are usability hints only.
