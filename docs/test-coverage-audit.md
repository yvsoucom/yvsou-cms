SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-FileContributor: Lican Huang
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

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
| Booking | `BookingWorkflowTest` (14 feature tests), `BookingTest` | Backend request/upload/download and permission boundaries are covered. No dedicated booking Blade page or booking-specific browser UI route currently exists |
| Domains and memberships | Domain edit authorization, membership status, group authorization, API lifecycle/security and transaction tests | Expand web-controller journeys for create/edit/trash/restore/rights changes, member join/approval/block/leave, invalid transitions and rendered UI states |
| Posts, comments and revisions | `PostWorkflowAuthorizationTest` (23 feature tests), API post/comment tests, revision service tests, private-domain and file-access security tests; Playwright guest-route checks | Backend creation/editing, revisions, comments/replies, audit status, trash/restore/delete, copy/move, language changes and local-file metadata are covered. Seeded authenticated browser journeys and comment moderation remain outstanding |
| Files and attachments | Protected-file, file-library and API file security tests | Cover browser upload/process-upload/library selection, size/type errors, failed storage, association and download journeys |
| Groups | Group authorization and group-message security tests | Add complete join/invite/approval/visibility/leave and browser workflows, including pending/blocked states |
| Messaging and notifications | API message/notification authorization, group-message tests, message service tests, `MessageCenterControllerTest` (5 feature tests), message-center Playwright page-render test | Seeded browser message lifecycle, authenticated read/unread refresh behavior, reply/delete UI, notification navigation, and admin broadcast/group-message workflows remain to be tested |
| Administration | Custom configuration security and mail-setting encryption tests; updater service tests; plugin-related service tests | Add controller/route and browser coverage for user center, mail/config forms, plugin upload/toggle/delete, cast messages and updater outcomes |
| Search | Search service and URL service unit tests | Add route/controller feature tests for validation, empty results, pagination, access filtering and browser search behavior |
| Locale, help, CAPTCHA and toggles | Locale security test | Help routes/views, CAPTCHA verification and public toggle behavior need direct tests |
| WebSocket | Authentication/disabled-by-default feature tests and service tests | Verify browser reconnect/error behavior and authenticated message flow where the frontend exposes it |
| Installer and database portability | Installer wizard/recovery/access tests plus MySQL 8.4 and PostgreSQL 17 compatibility workflows | Retain as regression gate; extend only when installer behavior changes |
| Livewire and frontend components | Livewire unit tests and frontend Vitest tests | Identify components without user-interaction tests and add browser checks for the important integrated flows |

## Booking findings and current remediation

The booking feature currently exposes authenticated POST endpoints for requesting a file and uploading the response, plus an authenticated GET endpoint for downloading. There is no dedicated booking Blade page or booking-specific UI route in `routes/booking.php`; therefore a real human-style booking UI journey cannot be claimed until the product has a browser-facing entry point. The backend workflow can and should still be tested through Laravel HTTP feature tests, and browser tests can later verify the UI integration if one is added.

The original feature test called its requester an authenticated reader but used an administrator account and created no active domain/post association. That bypassed the ordinary reader's real permission path. The expanded feature suite now has 14 booking workflow tests. It creates a public domain with read permissions and uses an ordinary user; additional cases cover private/unpublished denial, guest access, requester/provider downloads, invalid and oversized uploads, invalid lifecycle transitions, missing/misplaced files, and upload authorization. The model has two additional unit tests.

## Browser-testing baseline

The existing Playwright suite originally contained only three login-page scenarios. It did not exercise registration, authenticated dashboards, role-specific navigation, mobile layout, keyboard traversal, or core CMS tasks.

New browser scenarios have been added for:
- Registration through the visible form and arrival at the authenticated dashboard.
- Hiding administrator-only navigation from a regular account and denying direct access to the admin user-center route.
- Login form usability at a narrow mobile viewport.
- Keyboard traversal through the login controls.

These additions passed CI on the December 15, 2026 application-wide coverage commits. The current suite has eight browser tests, including guest denial for post creation/editing. It remains an initial improvement, not adequate browser coverage for the CMS as a whole.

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


## Verified results and defects found in the first application-wide pass

Verified on `dev-4` at code/test commit `c4ae479a208110a55f27d8a2e61b8d5e5a39c32c`:

- **500 PHPUnit tests passed, 1,656 assertions.**
- **6 Playwright browser tests passed**, including registration, role-aware dashboard navigation, mobile viewport layout and keyboard traversal.
- Frontend unit tests: **3 passed**; production asset build passed.
- MySQL 8.4 and PostgreSQL 17 installer compatibility passed.
- MySQL 8.4 and PostgreSQL 17 independent-process concurrency integration passed.
- SPDX header compliance passed.

### Application defects found and fixed

1. **Mail configuration fallback:** when `mail_settings` existed but had no sender settings, `AppServiceProvider` wrote null values over the valid `MAIL_*` configuration. Registration then failed while dispatching the email-verification notification. Database mail settings now override only non-empty values; environment/config defaults remain active for unset fields. Regression tests cover empty settings and partial overrides.
2. **Administrator navigation leak:** regular users saw a User Center link whose route is restricted to administrators. The dashboard now hides that link from non-admin users; the browser test checks both navigation visibility and direct-route denial.
3. **Domain metadata editor authorization:** the authenticated `domainview.editdomain` route rendered the metadata editor without checking ownership. It now requires domain metadata management permission. Missing localized metadata returns HTTP 404 instead of rendering a view that dereferences a null record. Feature tests cover non-owner denial, owner success and missing localized entries.

### Browser-test limitations

The browser suite now has six tests, but it is still an initial human-journey baseline, not complete CMS browser coverage. The booking feature currently has POST request/upload endpoints and a GET download endpoint, but no booking Blade page or booking-specific UI route. Backend booking behavior is covered; a real click-through booking journey must wait until a user-facing booking entry point exists.

### Next application areas to audit

- Web message center: direct messages, group broadcasts, system broadcasts, locale filtering, read-time state and message rendering.
- Domain/group workflows: creation, membership lifecycle, rights editing, trash/restore and seeded browser navigation. Group broadcast and member-message creation are now covered.
- Post workflows: core create/edit, revision, comment/reply, audit, copy/move and trash/restore backend coverage has been added; continue with comment moderation and seeded authenticated browser journeys.
- Admin controllers: plugins, updater, user center, mail/configuration; platform broadcast creation is now covered.
- Search, CAPTCHA, help, locale and public toggle controllers.
- Browser journeys for the CMS workflows that have actual UI entry points.

Workflow evidence:
- [Application test suite run 49527056246](https://github.com/yvsoucom/yvsou-cms/actions/runs/49527056246)
- [Database installer compatibility run 49527056495](https://github.com/yvsoucom/yvsou-cms/actions/runs/49527056495)
- [Database concurrency integration run 49527056297](https://github.com/yvsoucom/yvsou-cms/actions/runs/49527056297)
- [SPDX compliance run 49527056252](https://github.com/yvsoucom/yvsou-cms/actions/runs/49527056252)

## Web message-center controller and browser coverage — 15 December 2026

### Findings and remediation

Added `tests/Feature/MessageCenterControllerTest.php` with five HTTP-level behavior tests covering:

- Guest access is limited to unhandled global broadcasts in the current language; guests do not receive direct or group messages.
- Authenticated users receive only their own direct messages and group messages for active (`checked = 0`) domain memberships.
- Pending and absent group memberships do not expose group messages.
- Read-time state is read before the request advances the current user's timestamp for the active language.
- Message-body HTML is escaped in the rendered page.

The controller's direct inbox query previously filtered by recipient ID but did not require `cast_type = 0`. A group-cast row containing a recipient ID could consequently appear in the direct inbox without the corresponding active group membership. The query now explicitly restricts direct inbox records to direct-message type, with a regression test for this malformed/misrouted row.

The Blade view already escaped message bodies, but rendered timestamps with raw Blade output. Both mobile and desktop timestamp renderings now use escaped interpolation, keeping the read-time highlight as a normal conditional span.

Added `tests/e2e/message-center.spec.js`. Playwright opens the message-center route in Chromium and verifies the rendered table. This is a browser-rendering baseline; it does not yet simulate seeded message delivery or an authenticated user's complete message lifecycle.

### Verified CI

At commit `f31cbd9bc1dee3d2ff5b1330d32ce7bced9a73fe` on `dev-4`:

- **505 PHPUnit tests passed, 1,677 assertions.**
- Playwright browser tests: **7 passed**.
- Frontend unit tests: **3 passed**; production asset build passed.
- MySQL 8.4 and PostgreSQL 17 installer compatibility passed.
- MySQL 8.4 and PostgreSQL 17 independent-process concurrency integration passed.
- SPDX header compliance passed.

Workflow evidence:
- [Application test suite run 49532726728](https://github.com/yvsoucom/yvsou-cms/actions/runs/49532726728)
- [Database installer compatibility run 49532726693](https://github.com/yvsoucom/yvsou-cms/actions/runs/49532726693)
- [Database concurrency integration run 49532726633](https://github.com/yvsoucom/yvsou-cms/actions/runs/49532726633)
- [SPDX compliance run 49532726575](https://github.com/yvsoucom/yvsou-cms/actions/runs/49532726575)

Remaining message-center work: seed realistic messages for browser tests; exercise authenticated navigation, responsive/mobile presentation, and message freshness after refresh; audit the administrator broadcast-message controller and group-message creation workflows.

## Administrator broadcasts and group-message creation — 15 December 2026

### Findings and remediation

Added `tests/Feature/BroadcastMessageAuthorizationTest.php` with ten HTTP feature tests covering:

- Guest and non-admin denial for platform broadcast form and submission.
- Admin access to the platform broadcast form and successful current-language broadcast persistence.
- Required, string-type and 60,000-character message validation.
- Group-owner access to the group broadcast form and successful group broadcast persistence.
- Non-owner denial for group broadcast and direct-to-member message endpoints.
- Successful direct messaging to multiple active group members.
- Rejection of pending, blocked and unrelated recipients without partial delivery.
- Recipient-selection page validation for array shape, user existence and active membership.
- Nonexistent group IDs and invalid workflow payloads.

The group-manager middleware resolves the group ID from the route or submitted request and checks that the target is a real top-level group and that the authenticated user can manage its rights. The feature tests exercise that boundary through the actual routes.

The audit identified two implementation improvements:

1. The platform broadcast controller previously required a message but did not constrain its type or length. It now accepts only a string up to 60,000 characters, matching the group-message limit. An unused `cast_type` mass-assignment attribute was removed from the platform broadcast model creation; the platform broadcast table has no such column.
2. The group direct-message workflow previously checked active membership and then inserted recipient rows in a loop without a transaction. It now locks the active membership rows and inserts the full recipient batch inside a database transaction. A recipient batch is rejected as a whole if any requested user is pending, blocked, or not a member of that group. The intermediate recipient-selection endpoint now validates an array of distinct existing users and verifies active membership before rendering the message form.

Expanded the registered-user Playwright journey to verify that a regular user receives HTTP 403 when opening the administrator platform-broadcast form.

### Verified CI

At implementation commit `e4048bb05fbc5ed211a24c7e32bc4baa4eaa652d` on `dev-4`:

- **515 PHPUnit tests passed, 1,730 assertions.**
- Playwright browser tests: **7 passed**.
- Frontend unit tests: **3 passed**; production asset build passed.
- MySQL 8.4 and PostgreSQL 17 installer compatibility passed.
- MySQL 8.4 and PostgreSQL 17 independent-process concurrency integration passed.
- SPDX header compliance passed.

Workflow evidence:
- [Application test suite run 49534575773](https://github.com/yvsoucom/yvsou-cms/actions/runs/49534575773)
- [Database installer compatibility run 49534575775](https://github.com/yvsoucom/yvsou-cms/actions/runs/49534575775)
- [Database concurrency integration run 49534575814](https://github.com/yvsoucom/yvsou-cms/actions/runs/49534575814)
- [SPDX compliance run 49534575735](https://github.com/yvsoucom/yvsou-cms/actions/runs/49534575735)

Remaining work: add seeded browser workflows for an administrator creating a platform broadcast and a group owner sending group broadcasts/direct messages; then continue with post moderation, domain membership administration, and the remaining admin controllers.

## Post, comment, revision and local-file workflows — 15 December 2026

### Coverage added

Added and expanded `tests/Feature/PostWorkflowAuthorizationTest.php` to 23 HTTP feature tests. Coverage now includes:

- Domain write permission checks for standard and local-editor post creation.
- HTML sanitization and creation of the post-to-domain association.
- Post-owner authorization for edit, revision, restore and lifecycle operations.
- No-op edit transaction safety and title-only revision snapshots.
- Revision reconstruction and restoration using monotonically increasing version numbers, including restoring an older revision after later edits.
- Comment submission bound to an actual post/domain association; replies must reference a comment on the same post.
- Stored comment HTML is escaped when rendered.
- Guest denial, non-owner denial, audit status transitions, exact mapping checks for trash/restore/permanent deletion, destination write permission, duplicate copy prevention and configured-language validation.
- Local-file reference metadata creation and update.

### Defects found and fixed

1. **Post creation route parameter handling:** `create/{groupid}` and `localcreate/{groupid}` originally validated `groupid` as request input even though it is a route parameter. Authorized users received a validation redirect rather than the creation page. Both actions now use the route parameter and enforce the domain write gate.
2. **Revision no-op transaction leak:** an unchanged edit returned after `DB::beginTransaction()` without closing the transaction. The no-change comparison now occurs before opening the transaction.
3. **Title-only edits:** the controller treated the absence of a content diff as an error. Title-only revisions now store a content snapshot; `ReversionService` recognizes snapshots during reconstruction.
4. **Revision number collision on restore:** restoring an older revision used the selected revision's version number as the base for the new revision. Restore now appends after the current maximum version.
5. **Revision restore response handling:** the route now propagates a failed restore result instead of always returning JSON success.
6. **Group association boundaries:** trash, restore, audit and permanent deletion now require the exact post/domain mapping. Permanent deletion requires the mapping to be trashed first.
7. **Copy/move and language boundaries:** duplicate post associations and same-group copy/move are rejected; destination group write permission is required; language moves reject IDs not present in the configured language set.
8. **Local-file editor was incomplete:** the route referenced a nonexistent `localstore` action, the local editor submitted to a nonexistent `post.update.local` route, and the view referenced properties absent from `DomainPost`. Added nullable `domain_posts.local_file` metadata with an idempotent migration, implemented the localstore alias through the common authorized create workflow, and repaired the local editor to use the shared update route and real model fields. The path is stored as reference metadata; this does not make the client machine's local file accessible to the server.

### Verified CI

At code/test commit `fa1fc6a9f3d18dfc5fb323f61c131fcfe5298606` on `dev-4`:

- **538 PHPUnit tests passed, 1,833 assertions.**
- Playwright browser tests: **8 passed** (including guest denial for post create/edit routes).
- Frontend unit tests: **3 passed**; production asset build passed.
- MySQL 8.4 and PostgreSQL 17 installer compatibility passed, including the new local-file column migration.
- MySQL 8.4 and PostgreSQL 17 independent-process concurrency integration passed.
- SPDX header compliance passed.

Workflow evidence:
- [Application test suite run 49538320108](https://github.com/yvsoucom/yvsou-cms/actions/runs/49538320108)
- [Database installer compatibility run 49538320127](https://github.com/yvsoucom/yvsou-cms/actions/runs/49538320127)
- [Database concurrency integration run 49538320105](https://github.com/yvsoucom/yvsou-cms/actions/runs/49538320105)
- [SPDX compliance run 49538320112](https://github.com/yvsoucom/yvsou-cms/actions/runs/49538320112)

### Remaining post-workflow gaps

- Comment moderation and approval/rejection workflow, if supported by the product's current UI.
- Seeded authenticated Playwright journeys for revision history and restore, copy/move, and local-file metadata interactions.
- Browser-level file-library and local-file metadata interactions.
- Explicit tests for concurrent duplicate copy/move requests and race-safe mapping uniqueness; current database concurrency workflows test other application contention paths.



### Authenticated browser workflow completed

The isolated CI browser database now has deterministic fixtures supplied by E2EBrowserSeeder, which is guarded to run only when APP_ENV=testing. The Playwright suite signs in through the browser, opens a seeded post from its domain listing, creates a post through the web form, edits it through the action menu/editor, and submits a top-level comment through the comment form.

At commit 0cbfe3f26f714191a66a4a200146a5c565426325:
- 9 Playwright browser tests passed, including the new authenticated post/comment workflow.
- 538 PHPUnit tests passed with 1,833 assertions.
- 3 frontend unit tests passed and the production asset build passed.
- MySQL 8.4 and PostgreSQL 17 installer compatibility passed.
- SPDX compliance passed.

The browser workflow does not yet cover revision history/restore, copy/move, comment moderation, or file-library upload/download. Those remain separate coverage gaps.


## Authenticated browser expansion: revisions, copy/move, and file library — 15 December 2026

At commit 4005310d908dd5ff7d4dd4fb832f0e823305ffe7, the seeded Playwright suite now covers the following end-to-end workflows through the rendered application:

- Post creation, editing, and comment submission by an authenticated owner.
- Revision history retrieval and restoration of an earlier version.
- Copying a post into a second owner-managed domain.
- Moving a separate post into the destination domain, with source/destination listing assertions.
- Uploading an image through the editor's upload dialog, inserting it from the file-library modal, saving the post, and verifying the protected image renders from private storage.

The E2E seeder creates both domains and the movable post in the disposable CI database only. It is guarded by APP_ENV=testing. The upload test uses unique content per attempt to remain retry-safe with content-addressed upload storage.

### Comment moderation audit result

Comment moderation is not currently a browser-testable workflow. The web route set has comment submission and comment-rights configuration, but no moderator-facing approve/reject route or page. The API update request permits content and parent changes but not the comment approval flag. Although the data model has a comment_approved field and the API read endpoints filter for approved comments, there is no current UI or authorized approval transition to exercise. Do not treat this as tested moderation; it is a product capability gap.

### Verified CI at code/test commit 4005310d908dd5ff7d4dd4fb832f0e823305ffe7

- **538 PHPUnit tests passed, 1,833 assertions.**
- **10 Playwright browser tests passed.**
- Frontend unit tests: **3 passed**; production asset build passed.
- MySQL 8.4 and PostgreSQL 17 complete web installer compatibility passed.
- MySQL 8.4 and PostgreSQL 17 independent-process concurrency integration passed.
- SPDX header compliance passed.

Workflow evidence:
- [Application test suite run 49545226097](https://github.com/yvsoucom/yvsou-cms/actions/runs/49545226097)
- [Database installer compatibility run 49545226124](https://github.com/yvsoucom/yvsou-cms/actions/runs/49545226124)
- [Database concurrency integration run 49545226156](https://github.com/yvsoucom/yvsou-cms/actions/runs/49545226156)
- [SPDX compliance run 49545226110](https://github.com/yvsoucom/yvsou-cms/actions/runs/49545226110)

### Remaining gaps

- Implement an actual comment moderation workflow before adding approve/reject UI tests.
- Browser tests for local-file metadata editing.
- Race-focused duplicate copy/move and mapping uniqueness tests.
- Booking browser workflow only after a real browser-facing booking page exists.



### Latest verification update — 15 December 2026

The expanded authenticated browser suite and all CI workflows were rerun successfully at `0e349ed8b36954116fc75548c40b76b16c64df06` on `dev-4`:

- PHPUnit: **538 passed, 1,833 assertions**.
- Playwright: **10 passed** (2 workers), including authenticated post creation/edit/comment, revision restoration, cross-domain copy/move, and editor upload/file-library insertion with protected image rendering.
- Frontend unit tests: **3 passed**; production asset build passed.
- MySQL 8.4 and PostgreSQL 17 complete web installation passed.
- MySQL 8.4 and PostgreSQL 17 independent-process contention checks passed.
- SPDX header compliance passed.

Latest CI evidence:
- [Application test suite run 49545705527](https://github.com/yvsoucom/yvsou-cms/actions/runs/49545705527)
- [Database installer compatibility run 49545705526](https://github.com/yvsoucom/yvsou-cms/actions/runs/49545705526)
- [Database concurrency integration run 49545705555](https://github.com/yvsoucom/yvsou-cms/actions/runs/49545705555)
- [SPDX compliance run 49545705506](https://github.com/yvsoucom/yvsou-cms/actions/runs/49545705506)

The earlier 4005310... verification entry is superseded by this run. Remaining gaps are product/coverage work, not failed checks: a real comment moderation capability does not yet exist; local-file metadata editing and race-focused duplicate copy/move cases remain to be added. Booking has no browser-facing page, so no browser booking journey is claimed.


### Latest verification — 15 December 2026

The latest verified branch head is `789c8cebb32b6713518b9eaab3122352713ce47e` on `dev-4`. This supersedes earlier verification entries in this document.

- PHPUnit: **538 passed, 1,833 assertions**.
- Playwright: **10 passed** across two workers. Coverage includes authenticated post creation/editing, comment submission, revision history and restoration, cross-domain copy and move, and editor upload/file-library insertion with protected image rendering.
- Frontend unit tests: **3 passed**; production asset build passed.
- Complete web installation passed on MySQL 8.4 and PostgreSQL 17.
- Database concurrency integration passed on MySQL and PostgreSQL.
- SPDX header compliance passed.

CI evidence:
- [Application test suite run 49546336847](https://github.com/yvsoucom/yvsou-cms/actions/runs/49546336847)
- [Database installer compatibility run 49546336908](https://github.com/yvsoucom/yvsou-cms/actions/runs/49546336908)
- [Database concurrency integration run 49546336815](https://github.com/yvsoucom/yvsou-cms/actions/runs/49546336815)
- [SPDX compliance run 49546336878](https://github.com/yvsoucom/yvsou-cms/actions/runs/49546336878)

Remaining gaps: the application does not yet expose a moderator-facing comment approval/rejection workflow; local-file metadata editing still needs browser coverage; and race-focused duplicate copy/move tests remain separate from the existing contention suite. Booking browser coverage is not claimed because there is no browser-facing booking page.

## Local-file reference browser coverage — 15 December 2026

Added `tests/e2e/local-file-reference-workflow.spec.js` to exercise the local-file reference editor through Chromium as an authenticated domain owner:

- Create a local-reference post through the local-create form.
- Confirm the saved Windows-style path is prefilled when reopening the local editor.
- Change the value to a UNC/network-share path and verify it persists after reopening.
- Clear the optional reference and verify the empty value persists.

This is reference metadata only. It does not upload or expose a file from the user's workstation to the server.

### Verified CI

At commit `0ddabc2ff1c54c7f014044000bd0e443fc4b005f` on `dev-4`:

- PHPUnit: **538 passed, 1,833 assertions**.
- Playwright: **11 passed** across two workers, including the new local-file reference create/edit/clear browser journey.
- Frontend unit tests: **3 passed**; production asset build passed.
- Complete web installation passed on MySQL 8.4 and PostgreSQL 17.
- Independent-process API contention tests passed on MySQL and PostgreSQL (parallel membership join, grant creation, and token revocation).
- SPDX header compliance passed.

CI evidence:
- [Application test suite run 49551588426](https://github.com/yvsoucom/yvsou-cms/actions/runs/49551588426)
- [Database installer compatibility run 49551588476](https://github.com/yvsoucom/yvsou-cms/actions/runs/49551588476)
- [Database concurrency integration run 49551588409](https://github.com/yvsoucom/yvsou-cms/actions/runs/49551588409)
- [SPDX header compliance run 49551588447](https://github.com/yvsoucom/yvsou-cms/actions/runs/49551588447)

Remaining post workflow gaps: race-focused duplicate copy/move behavior and the moderator-facing comment approval/rejection capability. Booking still has no browser-facing page, so no browser booking journey is claimed.

## Post copy/move concurrency hardening — 15 December 2026

The post-to-domain association workflow is now protected at both the application and database layers:

- Added `PostDomainAssociationService` to execute copy and move inside transactions.
- The service locks the source `domain_post_ids` row with `SELECT ... FOR UPDATE` before checking the destination. Competing operations on the same source are serialized.
- Added migration `2026_12_15_000004_add_unique_post_domain_association.php` with a unique constraint on `(postid, groupid)`. It checks for existing duplicates and refuses to proceed with a descriptive error rather than silently deleting or merging user data.
- Updated the Laravel controller actions to use the transactional service while retaining post-management and destination-write authorization.
- Extended `scripts/test-db-concurrency.php` with independent PHP worker processes for duplicate copy, duplicate move, and two conflicting moves to different destinations.
- Added a PHPUnit assertion that the database itself rejects a duplicate post/domain association.

### Race outcomes verified on both databases

- Two simultaneous copies to the same destination: one succeeds, one receives HTTP 409; exactly one destination association remains.
- Two simultaneous moves of the same source to the same destination: one succeeds, the other receives HTTP 404 because the source association has already moved; exactly one association remains.
- Two simultaneous moves from the same source to different destinations: exactly one succeeds, the other receives HTTP 404; the post ends up associated with exactly one of the competing destinations.

### Verified CI at commit `3f311139f6e1287bd796c21cc33213d79fecb803`

- PHPUnit: **539 passed, 1,834 assertions**, including the database uniqueness test.
- Playwright: **11 passed**; frontend unit tests: **3 passed**; production asset build passed.
- MySQL 8.4 and PostgreSQL 17 complete web installer/migration checks passed.
- MySQL and PostgreSQL independent-process concurrency suites passed, including all three new post association races.
- SPDX header compliance passed.

CI evidence:
- [Application test suite run 49554637231](https://github.com/yvsoucom/yvsou-cms/actions/runs/49554637231)
- [Database installer compatibility run 49554637259](https://github.com/yvsoucom/yvsou-cms/actions/runs/49554637259)
- [Database concurrency integration run 49554637209](https://github.com/yvsoucom/yvsou-cms/actions/runs/49554637209)
- [SPDX header compliance run 49554637189](https://github.com/yvsoucom/yvsou-cms/actions/runs/49554637189)

The unique-index migration intentionally does not auto-repair pre-existing duplicate associations. If a live installation contains duplicates, the migration will stop and report one conflicting `postid/groupid` pair for explicit review. This avoids silently choosing which historical association metadata to retain.

Next gaps remain: moderator-facing comment approval/rejection capability, broader browser/controller audits, and booking coverage only if a user-facing booking interface is introduced.

## Comment moderation workflow — 15 December 2026

Implemented the previously identified moderator-facing comment approval/rejection capability:

- Added explicit comment states: `0 = pending`, `1 = approved`, and `2 = rejected`. Existing rows retain their migration default/current approved state; no historical comment data is rewritten.
- New comments submitted through both the web form and API are pending by default.
- Public post rendering filters both top-level comments and nested replies to approved comments only. Public comment API index/show already applied the approved-only rule; a feature test now guards it.
- Added an authenticated moderation queue for the post owner or an administrator who has the existing `canManagePaper` permission. It is scoped to the exact post/domain association.
- Moderators can approve or reject pending comments. The transition locks the comment row, verifies it is still pending, and rejects stale moderation attempts rather than overwriting a later decision.
- Added the moderation link and pending count to the post Actions menu for authorized post managers.
- Added feature tests for approval, rejection, public visibility, exact domain association, and non-owner denial; expanded the browser journey to approve one comment and reject another.
- Fixed comment notification delivery to use actual User recipients rather than anonymous on-demand mail recipients. The commenter receives a pending-submission notice, the post owner receives a moderation notice, and the original commenter receives reply notifications where appropriate.

### Verified CI at commit `e19c6cbe8cfb9f081ada1e3d478f0d64f3166444`

- PHPUnit: **542 passed, 1,865 assertions**.
- Playwright: **11 passed**, including real browser approval and rejection of comments.
- Frontend unit tests: **3 passed**; production asset build passed.
- MySQL 8.4 and PostgreSQL 17 complete installer/migration checks passed.
- MySQL and PostgreSQL independent-process concurrency suites passed.
- SPDX header compliance passed.

CI evidence:
- [Application test suite run 49557295490](https://github.com/yvsoucom/yvsou-cms/actions/runs/49557295490)
- [Database installer compatibility run 49557295396](https://github.com/yvsoucom/yvsou-cms/actions/runs/49557295396)
- [Database concurrency integration run 49557295449](https://github.com/yvsoucom/yvsou-cms/actions/runs/49557295449)
- [SPDX header compliance run 49557295341](https://github.com/yvsoucom/yvsou-cms/actions/runs/49557295341)

The queue currently treats the post owner (plus administrators where the existing `canManagePaper` policy grants access) as the moderator. It does not introduce a separate site-wide moderator role or new permission bit.

## Laravel controller, route, and booking coverage audit — 15 December 2026

Reviewed the `app/Http/Controllers` inventory against the `routes` files and existing `tests/Feature`, `tests/Unit`, and Playwright suites.

### Coverage map

- **API v1 controllers:** covered by API middleware/scope tests and feature integration suites for tokens, domains, memberships, permissions, posts, comments, files, messages, notifications, users, and demo tasks.
- **Authentication controllers:** covered by feature workflows for registration, login, password reset/update/confirmation, and email verification.
- **Admin controllers:** dedicated controller tests exist for cast messages, custom configuration, mail settings, plugins, updater, and user center; additional feature tests cover custom-config security and mail-setting encryption.
- **Domain/group controllers:** unit and feature coverage exists for domain view, group authorization, membership, group messaging, domain edit, and profile update.
- **Post/file controllers:** unit and feature coverage exists for post authorization/lifecycle, comment rights, file rights, file library, uploads, private-domain access, and protected-file delivery. Browser journeys cover post editing, comments/moderation, revisions, copy/move, local-file metadata, and file-library upload/insertion.
- **WebSocket and remote endpoint controllers:** covered by WebSocket authentication/disabled-by-default tests, network-policy and event-bus unit tests, and remote API allowlist/endpoint-security feature tests.
- **Booking controller:** its authenticated HTTP actions are covered by `tests/Feature/BookingWorkflowTest.php`; a dedicated unit controller test is not required for the HTTP behavior already exercised by that feature suite.

### Booking audit

The booking workflow now has **15 feature scenarios**, including request authorization, private/unpublished post rejection, provider-only upload, requester/provider download access, pending-download denial, file path confinement, missing-file handling, file type/size validation, repeat-upload denial, and cleanup when persistence fails after a file is stored.

There is currently **no booking Blade view or booking UI** in `resources/views`, and no view references the booking routes. The three booking routes are authenticated JSON/file endpoints. Therefore a human-style browser UI journey cannot honestly be claimed for booking yet; the existing authenticated HTTP feature tests are the correct coverage for the current API surface. A Playwright booking journey should be added only after a real booking interface is implemented.

### Current browser coverage and remaining gaps

The Playwright suite has five spec files and **11 passing browser tests**. It currently exercises authentication, post create/edit, comments and moderation, revision restore, copy/move, file-library upload/insertion, local-file reference editing, and the message center.

The audit did not find a major controller area with no test coverage at all. However, browser-level coverage is intentionally narrower than controller/feature coverage: domain/group management, profile editing, and several administrative screens still rely on feature/unit tests rather than human-style browser journeys. These are candidates for the next Playwright expansion.

### Verified CI at commit `d4e14228475c7192e1aeb9db74c20b03fce3e9be`

- PHPUnit: **543 passed, 1,870 assertions**.
- Playwright: **11 passed**; frontend unit tests: **3 passed**; production asset build passed.
- MySQL 8.4 and PostgreSQL 17 installer/migration checks passed.
- MySQL and PostgreSQL independent-process concurrency suites passed.
- SPDX header compliance passed.

CI evidence:
- [Application test suite run 49558734742](https://github.com/yvsoucom/yvsou-cms/actions/runs/49558734742)
- [Database installer compatibility run 49558734726](https://github.com/yvsoucom/yvsou-cms/actions/runs/49558734726)
- [Database concurrency integration run 49558735124](https://github.com/yvsoucom/yvsou-cms/actions/runs/49558735124)
- [SPDX header compliance run 49558734878](https://github.com/yvsoucom/yvsou-cms/actions/runs/49558734878)

## Domain/group browser workflow — 15 December 2026

Added `tests/e2e/domain-group-management.spec.js` to exercise the domain owner's group-visibility controls in Chromium:

- Sign in through the actual login page.
- Open the seeded domain's management page.
- Change the group from public to private using the visible form.
- Verify the page returns with the private-state confirmation and exposes the public action.
- Change it back to public and verify the corresponding state/action in the rendered page.

This adds a real browser journey for a Laravel web controller and its group-manager middleware, complementing the existing feature authorization tests.

### Verified CI at commit `c81c640343f9aa2f029f780994f23e950b9b0f89`

- PHPUnit: **543 passed, 1,870 assertions**.
- Playwright: **12 passed** across five browser spec files.
- Frontend unit tests: **3 passed**; production asset build passed.
- MySQL 8.4 and PostgreSQL 17 installer/migration checks passed.
- MySQL and PostgreSQL independent-process concurrency suites passed.
- SPDX header compliance passed.

CI evidence:
- [Application test suite run 49559599281](https://github.com/yvsoucom/yvsou-cms/actions/runs/49559599281)
- [Database installer compatibility run 49559599174](https://github.com/yvsoucom/yvsou-cms/actions/runs/49559599174)
- [Database concurrency integration run 49559599085](https://github.com/yvsoucom/yvsou-cms/actions/runs/49559599085)
- [SPDX header compliance run 49559599369](https://github.com/yvsoucom/yvsou-cms/actions/runs/49559599369)

## Profile browser workflow — 15 December 2026

Added `tests/e2e/profile-management.spec.js` to exercise the authenticated profile page in Chromium:

- Sign in through the actual login form.
- Open the profile edit page.
- Change the editable alias field and submit the real profile form.
- Reload the page and verify the saved value persists.

This extends human-style browser coverage beyond post/domain workflows to account profile management.

### Verified CI at commit `0dbc71a7cc44f175f84e074c2eb35fffc0ca2a24`

- PHPUnit: **543 passed, 1,870 assertions**.
- Playwright: **13 passed** across seven browser spec files.
- Frontend unit tests: **3 passed**; production asset build passed.
- MySQL 8.4 and PostgreSQL 17 installer/migration checks passed.
- MySQL and PostgreSQL independent-process concurrency suites passed.
- SPDX header compliance passed.

CI evidence:
- [Application test suite run 49560315307](https://github.com/yvsoucom/yvsou-cms/actions/runs/49560315307)
- [Database installer compatibility run 49560315429](https://github.com/yvsoucom/yvsou-cms/actions/runs/49560315429)
- [Database concurrency integration run 49560315147](https://github.com/yvsoucom/yvsou-cms/actions/runs/49560315147)
- [SPDX header compliance run 49560315186](https://github.com/yvsoucom/yvsou-cms/actions/runs/49560315186)


## Authenticated administration browser coverage — 15 December 2026

Added a deterministic administrator account to the isolated Playwright seeder and a real-browser test for the User Center route:

- The administrator signs in through the visible login form, follows the dashboard's User Center link, and loads the protected User Center page.
- A separately isolated regular-member browser context signs in and verifies that the administrator-only link is absent and direct navigation to the same route returns HTTP 403.
- Existing regular-user navigation assertions now match route-generated absolute URLs using suffix selectors. The first test attempt used exact relative-href selectors and failed to locate the legitimate absolute URL; this was a test-selector defect, not a missing dashboard link or application authorization defect.
- The test uses the existing role-based route boundary; it does not weaken or change authorization.
- Booking remains an authenticated file/API workflow with no booking page, so no booking browser journey is claimed.

### Verified CI at commit `bf0cad18271c5459ac5370060667e6956a9e667b`

- PHPUnit: **547 passed, 1,892 assertions**.
- Playwright: **14 passed**, including the new administrator/regular-user User Center journey.
- Frontend unit tests: **3 passed**; production asset build passed.
- Complete installer checks passed on MySQL 8.4 and PostgreSQL 17.
- SPDX header compliance passed.
- Database concurrency workflow was queued behind the preceding run at the time this audit entry was written; its result must be checked before declaring the entire CI matrix green.

CI evidence:
- [Application test suite run 49606559763](https://github.com/yvsoucom/yvsou-cms/actions/runs/49606559763)
- [Database installer compatibility run 49606559798](https://github.com/yvsoucom/yvsou-cms/actions/runs/49606559798)
- [Database concurrency integration run 49606559897](https://github.com/yvsoucom/yvsou-cms/actions/runs/49606559897)
- [SPDX header compliance run 49606560063](https://github.com/yvsoucom/yvsou-cms/actions/runs/49606560063)


## Group membership approval validation — 16 December 2026

### Findings and remediation

The group manager's `storeapprove` endpoint previously required `selected_users` but did not validate its structure or member identifiers. It then invoked the model approval operation in a per-user loop. This left malformed scalar input insufficiently constrained and made batch behavior harder to reason about.

The endpoint now:

- Requires a string group ID (maximum 255 characters).
- Requires `selected_users` to be an array containing 1–100 distinct integer IDs that exist in `users`.
- Locks matching pending membership rows and approves them in one database transaction.
- Updates only rows whose membership state is pending (`checked = 2)); blocked (`1`) and already-active (`0`) memberships remain unchanged.
- Preserves the existing group-manager middleware authorization boundary and redirect behavior.

Added feature coverage for scalar input rejection, duplicate IDs, nonexistent users, and successful multi-member approval. The existing blocked-member regression case remains in place to ensure a batch containing a blocked member does not unblock that account while a valid pending request is approved.

### Verification

Implementation commits on `dev-4`:
- Controller: `6eb2f5819c1b532a4109755e49e68f379f37b4eb`
- Feature tests: `ce32494b9ef096b559888df3d52c675c5aba4546`

CI results for these commits are pending and must be recorded after the GitHub Actions workflows complete.

## Private-group approval browser workflow — 16 December 2026

Extended `tests/e2e/domain-group-management.spec.js` to cover the complete private-group membership path using separate authenticated owner and member browser sessions:

- The owner changes the domain group from public to private through the rendered management form.
- The member submits a join request through the rendered domain page; the browser verifies the pending-request confirmation.
- The owner opens the group-management menu and navigates to the actual approval queue.
- The approval page renders the pending member's account row; the owner selects that row and submits the approval form.
- The member reloads the domain page and sees the active-membership leave action, with the join action absent.

This complements the feature-level tests for pending/active/blocked state transitions, invalid approval payloads, and manager authorization. The browser test exercises the rendered Blade page, menu interaction, form submission, redirects, session feedback, and the state transition as observed by a second user session.

### Verification status

The browser test change is committed on `dev-4` as `00046f09b137941cbdeeb3109f54d5bdd242172b`. CI has not yet completed for this commit; do not treat the new browser journey as verified until the application, installer, database, and compliance workflows finish.

Remaining group-management browser gaps after this addition include blocked-member presentation/remediation and the broadcast/direct-message UI flows. The existing feature suite continues to cover authorization and validation for the currently audited group endpoints.

The same browser journey was then extended to cover both manager messaging screens after the member is approved:

- The owner opens the broadcast composer, submits a group-wide message, and verifies the post-submit confirmation.
- The owner opens the active-member recipient list, selects the newly approved member, proceeds to the direct-message composer, submits a message, and verifies the post-submit confirmation.

This closes the previously listed browser-coverage gap for the group broadcast and direct-message composition flows. Recipient eligibility and all-or-nothing delivery remain independently asserted by `GroupMessageSecurityTest`; the browser test focuses on the real UI navigation and form journey. The updated browser test is committed as `f69a6c8d36636fb418399b895bd4efac314bd29c`; CI must be checked for the latest branch head before marking it verified.

## Group membership state presentation and browser coverage — 16 December 2026

### Finding

The domain page previously used `User::hasApplyJoinGroup()` as a binary check. Because that method intentionally matches any membership row, it treated pending (`checked = 2`), active (`checked = 0`), and blocked (`checked = 1`) members identically in the UI. The page therefore showed a normal “leave group” action to a blocked member even though `DomainName::quitGroup()` correctly refuses to delete a blocked membership. This was a UI-state defect, not an authorization bypass.

### Remediation

The domain page now uses the persisted membership status and renders four distinct states:

- No membership: show the join action.
- Pending: show a localized pending-approval message and a cancel-request action.
- Active: show the normal leave action.
- Blocked: show a localized blocked-membership explanation and no join/leave action.

Added the three status/action strings to the English, Chinese, French, and Japanese domain translation files. The Playwright seeder now creates a dedicated blocked account and membership after creating the test domain.

### Browser verification added

The group-management browser journey now checks the pending state after a page reload and verifies that the cancel-request action is presented. A separate browser test signs in as the blocked account and verifies the blocked explanation is visible while both join and leave controls are absent. The earlier browser journey also covers private join approval, group broadcast composition, and direct group-message composition.

Code commits on `dev-4`:
- Membership-state rendering and translations: see the individual commits in the branch history.
- E2E fixture and pending/blocked browser assertions: see the individual commits in the branch history.

CI for the latest branch head must complete before this expanded browser coverage is marked verified.

### Group-manager route authorization regression coverage

Added a consolidated feature test that verifies a non-manager receives HTTP 403 when opening the approval queue, broadcast composer, direct-recipient list, or direct-message composer, and when submitting approval, broadcast, or direct-message actions. This guards the shared `group.manager` middleware boundary across both GET pages and POST mutations, rather than testing only the visibility toggle route.

### Browser-test feedback and correction

The first browser run caught a Blade compilation error in the new membership-state view. The nested-call inline `@php(...)` expression did not compile correctly in this template and caused the domain page to return HTTP 500, which in turn made both browser assertions fail. Replaced it with Laravel's explicit `@php ... @endphp` block. The PHP syntax/PHPUnit suite had passed because Blade templates are compiled at request time; the browser test correctly exposed this missing view-rendering check. The corrected template is committed as `06bb354bf5c76d658a57326b741536bb107661ff`. The subsequent full CI run passed at code commit `9d8024bbe6ed08c9d48634e964b1c9af4fa1ae23`:

- PHPUnit: **552 passed, 1,914 assertions**.
- Playwright: **15 passed**, including private join approval, pending and blocked state presentation, group broadcast composition, and direct group-message composition.
- Frontend unit tests: **3 passed**; production asset build passed.
- Complete web installation passed on MySQL 8.4 and PostgreSQL 17.
- Database concurrency integration passed on MySQL and PostgreSQL.
- SPDX header compliance passed.

CI evidence:
- [Application test suite run 49658560657](https://github.com/yvsoucom/yvsou-cms/actions/runs/49658560657)
- [Database installer compatibility run 49658560647](https://github.com/yvsoucom/yvsou-cms/actions/runs/49658560647)
- [Database concurrency integration run 49658560674](https://github.com/yvsoucom/yvsou-cms/actions/runs/49658560674)
- [SPDX header compliance run 49658560719](https://github.com/yvsoucom/yvsou-cms/actions/runs/49658560719)

## Administration settings, plugin manager, and locale-file security — 16 December 2026

### Findings and remediation

The administration audit added real-browser coverage for the admin-only user center, mail settings, and plugin manager. The browser tests use separate administrator and ordinary-member sessions, verify the actual rendered page/form, and check direct-route denial for the member.

The mail-settings browser journey submits SMTP settings through the visible form and verifies that the values persist after redirect while the saved SMTP password is blank in the re-rendered form and absent from the page body.

The custom-page settings audit found that a locale's `pages.php` could be a symbolic link to a file outside `resources/lang/<locale>`. Because the controller includes this file for display and writes to it on update, a planted link could cause an out-of-directory PHP include or overwrite. The controller now rejects a symbolic link and checks the resolved file path remains within the validated locale directory. A regression test creates a temporary allowed locale whose `pages.php` points to an external temporary file and verifies that the controller rejects it.

### Current admin coverage and remaining gaps

- Mail settings: controller validation/persistence tests, encrypted-setting tests, and browser save/reload/password-redaction journey.
- Custom page settings: controller authorization/validation tests, locale allowlist/path security tests, and symlink-escape regression test. A browser save journey is still outstanding.
- Platform broadcast: controller authorization/validation/persistence tests exist; a browser submission journey is still outstanding.
- Plugin manager: route/controller role-boundary tests and browser admin-view/member-denial journey exist. Upload archive validation, enable/disable, theme switching, deletion, migration failure and rollback still need focused behavioral tests.
- Updater: controller role-boundary and release-check tests plus archive-safety, backup and preservation service tests exist. A full browser update/confirmation journey is not yet covered; update execution must remain isolated from production-like environments.
- User center: admin/member route access is covered in Playwright; the current controller returns an empty placeholder collection, so there is no substantive user-management workflow to exercise yet.

### Verified CI

At branch head `0fef44bef8e277b5f6390092924449f87b9c0dc0` on `dev-4`:

- **612 PHPUnit tests passed, 2,110 assertions.**
- **18 Playwright browser tests passed.**
- Frontend unit tests: **3 passed**; production asset build passed.
- Complete web installation passed on MySQL 8.4 and PostgreSQL 17.
- Existing database concurrency integration passed on MySQL and PostgreSQL; no new concurrency implementation was added.
- SPDX header compliance passed.

Workflow evidence:
- [Application test suite run 49705712375](https://github.com/yvsoucom/yvsou-cms/actions/runs/49705712375)
- [Database installer compatibility run 49705712339](https://github.com/yvsoucom/yvsou-cms/actions/runs/49705712339)
- [Database concurrency integration run 49705712373](https://github.com/yvsoucom/yvsou-cms/actions/runs/49705712373)
- [SPDX compliance run 49705712312](https://github.com/yvsoucom/yvsou-cms/actions/runs/49705712312)

Next administration work: add isolated tests for plugin ZIP upload and lifecycle actions, then test platform broadcast and custom-page settings through the browser. Continue the route-to-controller audit for remaining admin and public controllers.

## Plugin lifecycle and archive security tests — 16 December 2026

Expanded `tests/Unit/Http/Controllers/Admin/PluginControllerTest.php` beyond manager-page access and role checks. New behavior tests verify:

- Regular users cannot toggle, delete, switch, or upload plugins.
- The built-in `DefaultTheme` cannot be disabled or deleted.
- An enabled plugin cannot be deleted.
- A disabled theme cannot be activated.
- An administrator can enable an installed plugin, and the controller clears the config, route, and view caches after the state change.
- A ZIP archive containing a path-traversal entry is rejected before extraction; no escaped file or plugin directory is created.

The tests use isolated temporary plugin directories and archives and clean them up after each case. They do not execute uploaded plugin code or run plugin migrations. Remaining gaps include successful theme switching, successful deletion of a disabled plugin, symlink archive rejection, migration failure/partial-schema recovery, and a full successful plugin installation flow.

### Verified CI

At branch head `b1d7394672830281341a721f54750d4e955403c2` on `dev-4`:

- **618 PHPUnit tests passed, 2,133 assertions.**
- **18 Playwright browser tests passed.**
- Frontend unit tests: **3 passed**; production asset build passed.
- Complete web installation passed on MySQL 8.4 and PostgreSQL 17.
- Existing database concurrency integration passed on MySQL and PostgreSQL.
- SPDX header compliance passed.

Workflow evidence:
- [Application test suite run 49706035678](https://github.com/yvsoucom/yvsou-cms/actions/runs/49706035678)
- [Database installer compatibility run 49706035722](https://github.com/yvsoucom/yvsou-cms/actions/runs/49706035722)
- [Database concurrency integration run 49706035700](https://github.com/yvsoucom/yvsou-cms/actions/runs/49706035700)
- [SPDX compliance run 49706035697](https://github.com/yvsoucom/yvsou-cms/actions/runs/49706035697)

## Search visibility and public-help browser coverage — 16 December 2026

### Search findings and remediation

The keyword-post search path previously logged each complete post record before applying the post/domain access check. Since the record includes `post_content`, private content could be copied into application logs even when the visitor was not authorized to read it. Removed the unfiltered record and row debug logging from keyword and personal-keyword search. A regression test now verifies the search path does not emit those info logs.

Personal directory and group search results previously relied on owner/membership rows without checking the complete domain lifecycle path. A trashed directory could therefore remain in a user's personal directory list, and an active membership row could keep a group listed after its domain was trashed. These methods now require an active domain path and omit trashed directory records. Keyword directory search now also rejects a child whose registered parent has been trashed.

Added service tests for private-content log safety, personal directory results, personal group results, and a child directory below a trashed parent. Existing controller tests continue to cover blank/invalid terms, unknown actions, and guest redirects for personal search actions. Directory title search retains the translated-title-first and canonical-title fallback behavior.

### Administration browser journeys

Extended the Playwright admin journey to open the current-locale custom-page settings form, verify all four content fields are rendered, submit a platform broadcast through the real form, and verify ordinary members receive HTTP 403 for both admin routes. This complements the existing admin user-center, mail-settings, and plugin-manager browser checks.

### Remaining search/help/CAPTCHA gaps

- Authenticated personal keyword/directory/group search still needs seeded end-to-end coverage, including empty states and inaccessible/trashed results.
- Directory keyword search needs a full controller/browser fixture with visible and hidden domains across public/private membership states.
- Help pages/search have controller rendering, matching, validation and empty-result tests; browser navigation and keyboard interaction remain outstanding.
- CAPTCHA tests cover screen rendering and required-field failures. A deterministic successful CAPTCHA verification test, rate-limit behavior, session expiry/reset, and the BLOCKBOT layout journey remain outstanding.
- The public list-toggle cookie has tests for missing, true and malformed cookie values; browser-level persistence across refresh and preference interaction remains outstanding.

### Verified CI

At branch head `e7421c1f4f143f2f2753c08010f6e6829ea513dc` on `dev-4`:

- **622 PHPUnit tests passed, 2,141 assertions.**
- **19 Playwright browser tests passed.**
- Frontend unit tests: **3 passed**; production asset build passed.
- Complete web installation passed on MySQL 8.4 and PostgreSQL 17.
- Existing database concurrency integration passed on MySQL and PostgreSQL.
- SPDX header compliance passed.

Workflow evidence:
- [Application test suite run 49706834303](https://github.com/yvsoucom/yvsou-cms/actions/runs/49706834303)
- [Database installer compatibility run 49706833967](https://github.com/yvsoucom/yvsou-cms/actions/runs/49706833967)
- [Database concurrency integration run 49706833940](https://github.com/yvsoucom/yvsou-cms/actions/runs/49706833940)
- [SPDX compliance run 49706833984](https://github.com/yvsoucom/yvsou-cms/actions/runs/49706833984)

Next: add browser-level personal search and CAPTCHA/BLOCKBOT journeys, then continue route/controller coverage for remaining public and user-facing endpoints.

## Personal-search browser journey — 16 December 2026

Added a Playwright journey covering the rendered search form with separate guest and authenticated-member states:

- A guest sees public keyword and directory search controls, but not personal keyword or personal directory/group actions.
- A guest submits a public keyword search and sees the empty-results state.
- A signed-in member sees the personal search controls and can submit a personal keyword search.
- The member can open the personal directory and personal group result pages through the visible form actions.

This complements the service tests for private-content log safety and active-domain filtering, and controller tests for guest redirects, invalid terms and unknown actions. It does not yet verify seeded search hits and clickable result navigation across multiple access levels.

### Verified CI

At branch head `298a41553dcf655ec11176cd9894562de0ae5a6a` on `dev-4`:

- **622 PHPUnit tests passed, 2,141 assertions.**
- **20 Playwright browser tests passed.**
- Frontend unit tests: **3 passed**; production asset build passed.
- Complete web installation passed on MySQL 8.4 and PostgreSQL 17.
- Existing database concurrency integration passed on MySQL and PostgreSQL.
- SPDX header compliance passed.

Workflow evidence:
- [Application test suite run 49707254986](https://github.com/yvsoucom/yvsou-cms/actions/runs/49707254986)
- [Database installer compatibility run 49707255056](https://github.com/yvsoucom/yvsou-cms/actions/runs/49707255056)
- [Database concurrency integration run 49707255000](https://github.com/yvsoucom/yvsou-cms/actions/runs/49707255000)
- [SPDX compliance run 49707255071](https://github.com/yvsoucom/yvsou-cms/actions/runs/49707255071)

Next: add seeded search-result browser journeys and exercise the guest-verification/BLOCKBOT flow, including CAPTCHA failure, success, refresh and session-state behavior.

## CAPTCHA throttling and BLOCKBOT verification — 16 December 2026

### Remediation and test coverage

The public CAPTCHA verification POST route now uses Laravel's `throttle:10,1` middleware to limit repeated verification attempts to ten per minute per rate-limit key.

Expanded CAPTCHA controller tests to cover:
- Verification screen rendering.
- Missing/invalid answer rejection.
- Required drag-confirmation flag.
- Successful controller state transition using a test-only validator stub, confirming `human_verified` and the success flash.
- HTTP 429 after the configured number of repeated attempts.

Expanded application-layout tests for `BLOCKBOT=true`:
- An unverified guest sees the verification challenge and the protected page content is withheld.
- A guest with `human_verified=true` sees the page content and no longer sees the verification challenge.

Added a real-browser CAPTCHA journey that opens the challenge, checks that the answer and drag-confirmation controls are present, submits an incorrect answer, and verifies that the error is rendered and the answer field is cleared. The first browser assertion expected the rejected answer to remain in the field; the UI correctly cleared it, so the test was corrected to assert the safer behavior.

Limitations: successful CAPTCHA verification is controller-tested with the CAPTCHA validator stubbed, not by attempting to solve a generated image challenge in the browser. The browser suite verifies the incorrect-answer path. BLOCKBOT gating is covered at the rendered-layout level; a separate browser run with BLOCKBOT enabled is still outstanding.

### Verified CI

At branch head `964ebc569493c0d1838a052a1e72ad6d2d539263` on `dev-4`:

- **626 PHPUnit tests passed, 2,151 assertions.**
- **21 Playwright browser tests passed.**
- Frontend unit tests: **3 passed**; production asset build passed.
- Complete web installation passed on MySQL 8.4 and PostgreSQL 17.
- Existing database concurrency integration passed on MySQL and PostgreSQL.
- SPDX header compliance passed.

Workflow evidence:
- [Application test suite run 49708245420](https://github.com/yvsoucom/yvsou-cms/actions/runs/49708245420)
- [Database installer compatibility run 49708245356](https://github.com/yvsoucom/yvsou-cms/actions/runs/49708245356)
- [Database concurrency integration run 49708245341](https://github.com/yvsoucom/yvsou-cms/actions/runs/49708245341)
- [SPDX compliance run 49708245349](https://github.com/yvsoucom/yvsou-cms/actions/runs/49708245349)

Next: add a browser run with BLOCKBOT enabled, test preference-cookie persistence in the post list, and continue the remaining public/user-facing route audit.


## ALIST preference cookie browser coverage — 16 December 2026

Added browser-level checks for the public post-list ALIST preference:
- The dedicated `tests/e2e/list-toggle.spec.js` journey verifies the default OFF state, toggles it ON, reloads to verify persistence, toggles it OFF, and reloads again.
- A second journey in the post/comment browser suite verifies that the preference also survives reloads in an authenticated owner's session and can be toggled back to its original state.

These checks exercise the actual POST form, response cookie, redirect, rendered state, and refresh behavior. They complement the controller tests for missing, true and malformed cookie values.

### Verified CI

At branch head `3c31f1e8f336ebc78a57f4116489f8d2bfd6336b` on `dev-4`:

- **626 PHPUnit tests passed, 2,151 assertions.**
- **23 Playwright browser tests passed.**
- Frontend unit tests: **3 passed**; production asset build passed.
- Complete web installation passed on MySQL 8.4 and PostgreSQL 17.
- Existing database concurrency integration passed on MySQL and PostgreSQL.
- SPDX header compliance passed.

Workflow evidence:
- [Application test suite run 49708636410](https://github.com/yvsoucom/yvsou-cms/actions/runs/49708636410)
- [Database installer compatibility run 49708636278](https://github.com/yvsoucom/yvsou-cms/actions/runs/49708636278)
- [Database concurrency integration run 49708636306](https://github.com/yvsoucom/yvsou-cms/actions/runs/49708636306)
- [SPDX compliance run 49708636255](https://github.com/yvsoucom/yvsou-cms/actions/runs/49708636255)

Next: continue the remaining public/user-facing route audit and add seeded browser journeys for search-result navigation and BLOCKBOT-enabled request behavior.


## Public locale-file and verification-session hardening — 16 December 2026

### Public locale-file protection

The public `HomeController` pages previously included `resources/lang/<locale>/pages.php` directly. That bypassed the symlink check added to the administrator custom-page settings controller. The public page loader now:
- Requires the active locale to be in the configured language allowlist and match the supported locale-code format.
- Resolves the language directory and confirms it remains under `resources/lang`.
- Rejects a symlinked `pages.php` and verifies the resolved file remains inside the language directory.
- Returns the safe "Content not found." fallback for unsupported or unsafe locale files.

A regression test temporarily replaces the English `pages.php` with a symlink to an external temporary file, requests the public About page, verifies the fallback is rendered, and restores the original file in a `finally` block.

### CAPTCHA refresh and verification-session lifecycle

- The standalone `/verify` page and BLOCKBOT guest-verification panel both expose CAPTCHA refresh controls.
- The browser journey now clicks Reload and verifies the image URL changes before submitting an incorrect answer; the error is rendered and the answer field is cleared.
- Layout tests verify the BLOCKBOT guest challenge markup, protected-content withholding, verified-session display, and the guest CAPTCHA refresh script.
- Authentication tests verify a completed guest verification survives login session regeneration and is removed on logout.
- CAPTCHA verification POST attempts are rate-limited to ten per minute. Controller tests cover invalid input, required drag confirmation, successful state transition using a test validator stub, and HTTP 429 throttling.

The generated CAPTCHA answer is never read or extracted by browser automation. Successful image-challenge solving remains intentionally unautomated; the controller success path is tested with a deterministic validator stub.

### Latest verified CI

At branch head `621e859b6ccdad873493f5dc03f50ea1e06ab743` on `dev-4`:

- **629 PHPUnit tests passed, 2,166 assertions.**
- **23 Playwright browser tests passed.**
- Frontend unit tests: **3 passed**; production asset build passed.
- Complete web installation passed on MySQL 8.4 and PostgreSQL 17.
- Existing database concurrency integration passed on MySQL and PostgreSQL; no new concurrency implementation was added.
- SPDX header compliance passed.

Workflow evidence:
- [Application test suite run 49710090169](https://github.com/yvsoucom/yvsou-cms/actions/runs/49710090169)
- [Database installer compatibility run 49710090103](https://github.com/yvsoucom/yvsou-cms/actions/runs/49710090103)
- [Database concurrency integration run 49710090185](https://github.com/yvsoucom/yvsou-cms/actions/runs/49710090185)
- [SPDX compliance run 49710090149](https://github.com/yvsoucom/yvsou-cms/actions/runs/49710090149)

Next: continue seeded public search-result navigation coverage, inspect remaining public/user-facing controllers, and keep the browser and database matrix running on `dev-4`.


## Shared Web/API services and post/domain concurrency audit — 19 December 2026

### Shared business logic and authorization

The Web and API layers now converge on shared service decisions for the post/domain/comment paths audited in this pass:

- `PostAccessService::canManagePost()` centralizes post-owner and configured-administrator authority. The API controller previously also accepted `revised_author` and bypassed the configured administrator override; it now uses the same `User::canManagePaper()` policy as the Web controller.
- `PostCommentService` owns comment creation, update, deletion and moderation for both transports. Creation sanitizes HTML, binds replies to comments on the same post, and verifies an active domain association. API-level moderation now uses the same pending-only transition and post-owner authority as Web moderation.
- `DomainLifecycleService` owns domain trash, restore and permanent deletion for Web and API controllers. Descendant trash state remains independent of its parent's state; an owner can manage a child record even while an ancestor is trashed. Permanent deletion still refuses a subtree containing an active or missing descendant.
- `PostDomainAssociationService` owns post copy/move transactions. It acquires active domain-path locks in deterministic order, then the post row, then the association row.
- Permanent domain-subtree deletion locks domain rows root-to-leaf, locks associated posts in ascending ID order, then locks/removes subtree associations. Posts and comments are retained when another domain still references the post; orphaned posts and their dependent comments/revisions are removed atomically.

### Defects found and corrected

1. **API post-management policy drift:** revised authors could manage posts through the API although the Web controller did not grant that authority. Both now call the shared `PostAccessService` method.
2. **API comment moderation with a null domain context:** the shared service previously passed a nullable group ID to a non-null association helper. API moderation now checks whether the post has any active domain association; Web moderation checks its exact association and active path.
3. **Comment active-association validation:** the API path now rejects a post with no active domain association, matching the Web path.
4. **API post-creation transaction capture:** the transaction closure referenced the shared access service without capturing it. The closure now captures the service; an API integration test exercises authorized creation.
5. **Concurrency harness drift:** worker calls no longer matched the current copy/move service signatures, and missing associations were not translated to the expected HTTP 404 result. The worker arguments and exception mapping have been corrected. Domain deletion fixtures now use isolated numeric identifiers to avoid touching unrelated dictionary IDs.
6. **Descendant lifecycle independence:** trashing a child beneath a trashed parent was incorrectly rejected by a full active-path check. Trash now changes only the selected domain record, consistent with restore and the independent-child lifecycle rule.

### Regression coverage added or extended

- `tests/Unit/Services/DomainServiceTest.php`: shared lifecycle state transitions, independent child trash/restore, shared-post retention, orphan cleanup, and refusal to delete a subtree with an active descendant.
- `tests/Feature/Api/ApiAuthorizationBoundaryTest.php`: API comment moderation authority and pending-only transitions, API post-management parity with Web, API post creation through the shared domain-write policy, and API domain lifecycle transitions/owner checks.
- `tests/Unit/Api/CommentApiTest.php`: moderation route middleware and `comments.write` scope.
- `tests/Feature/PostWorkflowAuthorizationTest.php`: shared Web/API comment sanitization expectation.
- `scripts/test-db-concurrency.php`: real independent-process post copy/move contention and permanent-domain-deletion/post-edit contention, with corrected worker argument and result handling.
- `docs/api/openapi.yaml`: comment approve/reject endpoints and updated comment-author/post-owner descriptions.

### Validation status

- SPDX header compliance passed on intermediate commits in this pass.
- The application test and database concurrency workflows were repeatedly cancelled while successive commits were being pushed to `dev-4`; those cancellations are not test failures, but they also do not establish a passing result.
- A final uninterrupted PHPUnit, frontend/Playwright, installer-compatibility and MySQL/PostgreSQL concurrency run is still required for this batch. No unexecuted test is reported as passed.

Continue on `dev-4`; do not merge this audit batch to `main`.


### Follow-up: shared post creation and API entitlement parity — 19 December 2026

The shared-service pass was extended to post creation:

- Added `PostCreationService` as the single transactional path for Web and API post creation. It locks and validates the active domain path, checks the shared `PostAccessService` write policy, sanitizes title/content, creates the post, and creates its domain association atomically.
- The Web controller retains editor-specific relative-URL normalization and local-file metadata; the API controller retains its validated rights/canzip options and defaults. Both now delegate persistence and authorization to the same service.
- Web and API post title validation now matches the database's 220-character column limit.
- Web copy/move destination checks now use `PostAccessService::canWriteToDomain()`, avoiding a second authorization implementation.
- API domain trash, restore, permanent deletion and trash listing now enforce the same Pro entitlement gate that the Web lifecycle actions already enforce. The API lifecycle feature test verifies the disabled-Pro denial as well as the owner-authorized lifecycle transitions.
- API comment creation's content limit now matches the Web limit (10,000 characters), and the OpenAPI contract has been updated accordingly.
- Booking upload now rechecks the active domain path and published post under the same domain → post → association → booking lock order used by permanent deletion. Uploads staged before a conflict are compensated by deleting the staged file.
- Permanent subtree deletion now removes booking rows for orphaned posts and schedules their private upload files for deletion after the outer transaction commits.
- The independent-process harness now races provider upload against permanent subtree deletion and verifies that neither a booking record nor an orphaned private file survives.

### Current verification state

<badge>Verified 19 December 2026</badge>

Final CI passed at commit `8abf5a8216115038ef6d323d71edeaba2fd90758` on `dev-4`:

- PHPUnit: **718 passed, 2,692 assertions**; targeted lifecycle regressions passed.
- Frontend Vitest: **3 passed**; Playwright: **33 passed**; production build passed.
- Installer wizard compatibility passed.
- Independent-process contention passed on **MySQL 8.4** and **PostgreSQL 17**, including post-edit/domain-deletion and booking-upload/domain-deletion races.
- SPDX header compliance passed.

Workflow evidence:
- [Application test suite](https://github.com/yvsoucom/yvsou-cms/actions/runs/50388849668)
- [Database concurrency integration](https://github.com/yvsoucom/yvsou-cms/actions/runs/50388849602)
- [SPDX Header Compliance](https://github.com/yvsoucom/yvsou-cms/actions/runs/50388849679)

Earlier cancelled workflow attempts and intermediate failures belong to superseded commits; they are not the result for this verified commit.


### Follow-up: domain lifecycle edge cases and validation reset — 19 December 2026

- Corrected domain trash so it changes only the selected domain record. It no longer requires the entire ancestor path to be active; this preserves the established independent-child rule and allows an owner to trash a child beneath an already-trashed parent.
- The API now reports an attempt to trash an already-trashed domain as HTTP 409 Conflict, matching the lifecycle regression test and distinguishing an invalid state transition from a missing resource.
- Added an API entitlement regression test covering trash, trash listing, restore, and permanent deletion while the Pro entitlement is disabled. The test also verifies that a denied request leaves the domain unchanged.
- Confirmed the comment sanitization regression test now asserts the sanitized stored value (\`hello\`) and verifies that script markup is not rendered. The earlier CI log showing the obsolete escaped-script expectation belongs to an earlier test revision.
- Confirmed the OpenAPI contract separates the 10,000-character comment-creation limit from the 60,000-character comment-update limit, matching the respective FormRequests.

The previous PHPUnit failure report was produced before these follow-up corrections and test updates. It must not be treated as the result for the current branch. Conversely, later cancelled workflow attempts do not establish a pass. A fresh, uninterrupted run on the updated \`dev-4\` head is still required.


### Follow-up: booking lifecycle and membership authorization concurrency — 19 December 2026

- **C-06 implemented:** booking uploads now stage the file, then lock candidate active domain paths root-to-leaf, the post, its active association rows, and finally the booking. The transaction rechecks publication state, provider ownership, active association, and pending booking state before setting \`relay\`. Failed checks remove the staged file.
- Permanent domain-subtree deletion now captures safe private booking paths for orphaned posts and removes those files only after the outermost database transaction commits. Shared posts retain their bookings and files while another association remains.
- Added functional API tests for upload rejection after a domain is trashed or a post is unpublished, plus a domain-service cleanup regression.
- Extended the independent-process MySQL/PostgreSQL harness to race provider upload against root/child trash and permanent subtree deletion. It verifies that the post, booking, domain rows, and any staged private file are absent after deletion.
- **C-07 implemented:** membership approval and removal now receive the actor explicitly. The service locks the active domain path root-to-leaf and rechecks current owner/administrator authority inside the transaction. Both API and Web approval paths use this service contract; API removal also maps the service's forbidden outcome consistently.
- Added API regression tests proving a former owner cannot approve or remove members after ownership has changed, and that membership rows remain unchanged.
- The API booking-request creation endpoint now has a 30-per-minute throttle.
- Raised the file-library modal above the rich-text editor toolbar to eliminate the pointer-interception flake in its Playwright workflow.

### Verified CI — 19 December 2026

Verified \`dev-4\` code at commit \`8abf5a8216115038ef6d323d71edeaba2fd90758\`:

- **718 PHPUnit tests passed, 2,692 assertions.**
- Installer wizard: passed (1 test, 28 assertions).
- PHP syntax scan, generated-test quality guard, and Laravel route registration: passed.
- Frontend unit tests: **3 passed**; production asset build: passed.
- Playwright browser tests: **33 passed**, with no flaky retries.
- Independent-process concurrency checks: **MySQL 8.4 passed** and **PostgreSQL 17 passed**, including the booking-upload/domain-deletion race.
- SPDX header compliance: passed.

Workflow evidence:
- [Application test suite run 50388849668](https://github.com/yvsoucom/yvsou-cms/actions/runs/50388849668)
- [Database concurrency integration run 50388849602](https://github.com/yvsoucom/yvsou-cms/actions/runs/50388849602)
- [SPDX compliance run 50388849679](https://github.com/yvsoucom/yvsou-cms/actions/runs/50388849679)

C-05 remains open as a product-policy decision: whether one requester may have only one active booking per post or may create multiple requests. No uniqueness constraint was added without that decision.
