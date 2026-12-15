# Application-wide test coverage audit

**Audit started:** 15 December 2026  
**Working branch:** `dev-4`  
**Scope:** Laravel web routes/controllers, middleware, policies and authorization, services, models, jobs/events/notifications, Livewire components, API endpoints, database behavior, frontend JavaScript, and real-browser user journeys.

This audit is deliberately broader than the API security audit. A passing API test does not prove that the corresponding Blade/controller workflow works, and a passing controller feature test does not prove that a person can complete the same task in a browser.

## Audit principles

- Map every registered route to its controller/action and middleware.
- Map each user-visible workflow to its backend behavior and persistence side effects.
- Test allowed, denied, invalid, missing-resource, empty-state, and failure/rollback paths.
- Keep API tests, Laravel HTTP feature tests, service/model unit tests, frontend unit tests, and browser E2E tests distinct; do not count one layer as a substitute for another.
- Use real browser interactions for UI claims: navigation, clicks, typing, form submission, uploads/downloads, refresh, back/forward, viewport changes, and keyboard operation.
- Do not use generated reflection/smoke tests as substitutes for meaningful behavior assertions.
- Record gaps and defects even when the existing implementation appears to work.
- Defer further parallel/concurrency expansion to a later phase; retain the already passing MySQL 8.4 and PostgreSQL 17 concurrency checks.

## Initial repository inventory

The current repository already has meaningful test coverage, but coverage is uneven:

| Area | Existing test evidence | Initial gap assessment |
|---|---|---|
| Authentication and accounts | Feature tests for authentication, registration, password reset/update, verification, profile security; browser tests for login form, recovery navigation and invalid credentials | Add complete browser registration/login/logout journeys, account settings and recovery interaction, mobile and keyboard checks |
| Booking | `BookingWorkflowTest`, `BookingTest` | Original feature tests did not prove ordinary-user read permission; missing requester/provider download success, guest, private/unpublished post denial, invalid/oversized upload, pending/missing/misplaced file and repeated fulfillment coverage. Expanded tests are being added |
| Domains and memberships | Domain edit authorization, membership status, group authorization, API lifecycle/security and transaction tests | Expand web-controller journeys for create/edit/trash/restore/rights changes, member join/approval/block/leave, invalid transitions and rendered UI states |
| Posts, comments and revisions | Post authorization integration, API post/comment tests, service tests, private-domain and file-access security tests | Expand web-controller coverage for create/edit/publish/trash/restore/delete/copy/move, revision restore/diff, comments/moderation and user-visible validation |
| Files and attachments | Protected-file, file-library and API file security tests | Cover browser upload/process-upload/library selection, size/type errors, failed storage, association and download journeys |
| Groups | Group authorization and group-message security tests | Add complete join/invite/approval/visibility/leave and browser workflows, including pending/blocked states |
| Messaging and notifications | API message/notification authorization, group-message tests, message service tests | Web message-center controller and browser read/unread, reply, delete, notification navigation and empty states need direct coverage |
| Administration | Custom configuration security and mail-setting encryption tests; updater service tests; plugin-related service tests | Add controller/route and browser coverage for user center, mail/config forms, plugin upload/toggle/delete, cast messages and updater outcomes |
| Search | Search service and URL service unit tests | Add route/controller feature tests for validation, empty results, pagination, access filtering and browser search behavior |
| Locale, help, CAPTCHA and toggles | Locale security test | Help routes/views, CAPTCHA verification and public toggle behavior need direct tests |
| WebSocket | Authentication/disabled-by-default feature tests and service tests | Verify browser reconnect/error behavior and authenticated message flow where the frontend exposes it |
| Installer and database portability | Installer wizard/recovery/access tests plus MySQL 8.4 and PostgreSQL 17 compatibility workflows | Retain as regression gate; extend only when installer behavior changes |
| Livewire and frontend components | Livewire unit tests and frontend Vitest tests | Identify components without user-interaction tests and add browser checks for the important integrated flows |

## Booking findings and current remediation

The booking feature currently exposes authenticated POST endpoints for requesting a file and uploading the response, plus an authenticated GET endpoint for downloading. There is no dedicated booking Blade page or booking-specific UI route in `routes/booking.php`; therefore a real human-style booking UI journey cannot be claimed until the product has a browser-facing entry point. The backend workflow can and should still be tested through Laravel HTTP feature tests, and browser tests can later verify the UI integration if one is added.

The original feature test called its requester an authenticated reader but used an administrator account and created no active domain/post association. That bypassed the ordinary reader's real permission path. The expanded test now creates a public domain with read permissions and uses an ordinary user; additional cases cover private/unpublished denial, guest access, requester/provider downloads, invalid and oversized uploads, invalid lifecycle transitions, missing/misplaced files, and upload authorization. CI verification is pending for the latest revision.

## Browser-testing baseline

The existing Playwright suite originally contained only three login-page scenarios. It did not exercise registration, authenticated dashboards, role-specific navigation, mobile layout, keyboard traversal, or core CMS tasks.

New browser scenarios have been added for:
- Registration through the visible form and arrival at the authenticated dashboard.
- Hiding administrator-only navigation from a regular account and denying direct access to the admin user-center route.
- Login form usability at a narrow mobile viewport.
- Keyboard traversal through the login controls.

These additions are being verified in CI. They are an initial improvement, not yet adequate browser coverage for the CMS as a whole.

## Priority order for the remaining audit

1. **P0 — Booking and file handling:** complete backend validation, access, storage and download behavior; resolve whether booking is intended to have a user-facing browser workflow.
2. **P1 — Core CMS web workflows:** domains, groups, posts, comments, revisions, uploads and message center. Build route/controller-to-view tests, including both success and denial paths.
3. **P1 — Administration:** exercise every admin route/controller and role boundary, especially plugin and updater operations.
4. **P1 — Browser E2E journeys:** register/login/logout, navigate dashboard, manage a domain, join/approve a group, create/edit a post, upload/download a file, comment, search and use messaging.
5. **P2 — Human usability and resilience:** mobile/tablet/desktop viewports, keyboard-only interaction, visible focus, form errors, empty states, refresh/back navigation, expired sessions, failed uploads and recoverable server errors.
6. **P2 — Coverage measurement:** add a supported PHP coverage driver in CI and report line/branch coverage by application area. Test totals alone are not a reliable coverage metric.

## Verification records

Each implementation pass must record:
- Exact branch head and changed files.
- Test cases added or corrected and the behavior each proves.
- Any implementation defect found and the corresponding fix.
- PHPUnit/frontend/Playwright results.
- MySQL/PostgreSQL results when schema or database behavior changes.
- Explicit limitations and untested workflows.

Do not merge this work to `main` as part of the audit; continue on `dev-4`.
