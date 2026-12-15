# Testing guide and coverage audit

## Commands

Run the complete PHP suite:

~~~bash
composer install
php artisan test
~~~

Run frontend unit tests, browser tests, and the production build:

~~~bash
npm ci
npm run test:unit
npm run test:e2e
npm run build
~~~

Or run both frontend test layers with:

~~~bash
npm test
~~~

Use a disposable test environment. Never run RefreshDatabase tests against a production database. PHPUnit uses SQLite in-memory storage and array cache/session drivers. Browser tests need a session driver that persists between HTTP requests; the CI Playwright job uses the file session driver so Laravel CSRF tokens survive the login form POST.

## Current inventory

The dev-4 tree currently contains 161 files under tests/, including 157 PHP test files. The suite includes database-backed and HTTP-level tests for:

- private/public post visibility, domain membership, grants, and authorization;
- API token scope escalation prevention, scope and expiry validation, token-list secret isolation, owner-only revocation, request audit records, request IDs, and usage review;
- booking ownership, protected uploads, private file downloads, API upload validation, per-user file listing, download authorization, and deletion ownership;
- web file-library owner isolation, latest-upload ownership, private upload failure cleanup, and API upload metadata-failure cleanup;
- WebSocket authentication, event dispatch, disabled-by-default behavior, and network policy;
- SMTP password encryption, blank-password preservation, and admin form redaction;
- remote API endpoint authorization and HTTPS host allowlisting;
- updater archive traversal, database backup, and preservation behavior;
- user registration persistence, password hashing, email-verification state, duplicate-email rejection, and password-confirmation validation.

## Reflection-smoke-test migration

The previous test audit found generated tests that reflected over every public method, supplied synthetic dummy values, and treated any thrown exception as a successful assertion. Those tests did not verify useful application behavior.

On dev-4, the identified generated reflection tests have now been replaced with behavior-oriented tests for:

- ErrorControllerTest, HelpControllerTest, DomainViewControllerTest, and SearchControllerTest;
- PluginControllerTest, UpdaterControllerTest, UserCenterControllerTest, and PreventReinstallTest;
- CacheLockTest, CacheTest, DomainAttachmentTest, DomainDictTest, DomainDownloadZipTest, DomainIdManageTest, DomainMsgReadTest, DomainMsgTemplateTest, DomainRightManagerTest, DomainSearchDirTest, DomainSearchKeyTest, DomainUserSearchKeyTest, DscloudMsgTypeTest, DscloudMsgModelTest, GroupEmailTest, InviteFriendTest, JobTest, JobBatchTest, LogTest, ProcessInviteFriendTest, and UserLogTest.

The empty MessageTest reflection placeholder was removed because its controller has no behavior to test. The obsolete root-level fill-tests-smart.php dummy-value generator is also absent from the current branch. The current branch has no ServiceContractTestCase.php; the service test classes were reviewed and use explicit behavior assertions rather than the former generic method-invocation contract.

A CI guard, scripts/check-test-quality.php, now rejects reintroduction of the known generated-test markers, skipped generated placeholders, generic service contract tests, dummy-value placeholders, and exception-as-success assertions.

## Additional behavior coverage

- User model and service tests cover role checks, secret-field serialization, password hashing, email verification reset, lookup, and deletion.
- Registration feature tests verify successful persistence, hashed credentials, initially unverified email, authentication, duplicate-email rejection, and mismatched-password rejection.
- API token security integration tests verify allowed/denied scope creation, duplicate and empty scopes, invalid expiry limits, accepted expiry boundaries, per-user token-list isolation, secret-field non-disclosure, and cross-user revocation denial.
- API file integration tests verify required-file handling, allowed file type and 20 MiB size limits, private storage paths, owner-only file listing, download authorization, cross-user deletion denial, and file-content removal on owner deletion.
- Installer recovery integration tests verify that command failures and thrown exceptions return generic errors without exposing raw diagnostics, failed migrations cannot write the installation marker, and a subsequent successful migration attempt can proceed.
- Post, domain, and search service tests cover persisted metadata, localized values, child IDs, title/content matching, and author-scoped results.
- Rights, comments, and locale tests cover permission-bit semantics, comment counts/ownership, reply counts, supported language IDs, and locale mapping.
- Cache, WebSocket supervisor, and updater tests cover file removal boundaries, invalid/disabled drivers, supervisor configuration, release lookup, outdated-version decisions, and malformed release metadata.
- Frontend tests cover jQuery global setup and application bootstrap. Playwright covers login-page rendering, password-recovery navigation, and invalid-credential handling.
- View component tests now verify rendered footer/header navigation, application layout metadata, and installer input attributes and old-input precedence.

## Schema mismatches found and corrected

Comparing model definitions with their migrations exposed defects that reflection smoke tests could not detect:

- DomainDownloadZip and DomainRightManager now use their auto-incrementing id primary keys as defined by their migrations.
- Log now maps the lowercase logid primary key and the actual fromUser / toUser columns.
- UserLog no longer references the nonexistent blog_id column; its language field maps to lang.
- GroupEmail.sDate is cast as a date, matching the migration's date column.
- ProcessInviteFriend maps the real user / friend composite identity and preserves both columns for updates and deletes.
- DomainMsgRead maps its userid / lang / readtime composite identity and preserves all three columns for updates and deletes.

Database-backed tests now exercise these persistence and key behaviors.

## CI verification status

The broad test audit, API token/file security coverage, installer recovery, group/post authorization remediation, and file-library authorization work are verified on dev-4 (15 December 2026). Latest application verification is at commit `24c7038d9d38e2454870f759a503d15ce0807a9a`:

- Application suite: passed. PHP syntax, generated-test quality guard, route registration, and installer wizard checks passed; PHPUnit completed with **431 tests passed and 1,289 assertions**.
- Frontend job: passed. Frontend unit tests, production asset build, and **3 Playwright browser tests** passed.
- Database installer compatibility: passed on **MySQL 8.4** and **PostgreSQL 17**.
- SPDX header compliance: passed.

Workflow evidence:
- [Application test suite run 49490377748](https://github.com/yvsoucom/yvsou-cms/actions/runs/49490377748)
- [Database compatibility run 49490377783](https://github.com/yvsoucom/yvsou-cms/actions/runs/49490377783)
- [SPDX compliance run 49490377774](https://github.com/yvsoucom/yvsou-cms/actions/runs/49490377774)

This verification confirms the tests and compatibility checks executed by these workflows; it does not imply that every product feature has exhaustive coverage. The browser suite uses file-backed sessions in CI so Laravel CSRF tokens survive browser login-form requests.

## Authorization boundary audit — group and post management (15 December 2026)

The audit found several authenticated web routes that did not consistently enforce the same authorization rules as the UI and API. The following remediations are now on dev-4.

### Group management

- Added a dedicated group-manager middleware to protect visibility changes, membership approval screens/actions, group broadcasts and direct group messaging, and related invite/audit actions.
- Authorization uses the existing `canUpdateDomainRights()` policy, preserving the configured `adminHasAllRights` behavior and domain-owner check.
- Membership approval now updates only pending (`checked = 2`) records; a crafted request cannot clear an owner-imposed block (`checked = 1`).
- The web leave-group path no longer lets a blocked member delete their own blocked membership and rejoin.

### Post management and domain isolation

- Post editing, update, revision listing/restoration, revision-diff viewing, trash/untrash, permanent deletion, audit-state changes, and move/copy/language actions now enforce the existing `canManagePaper()` owner/administrator policy.
- Creating a post and moving/copying a post into another domain require `WRITEDIR` permission for that domain.
- Move/copy/language updates now address `domain_post_ids` through the actual `postid` key rather than confusing it with the association row's `id`.
- Permanent deletion now removes a post only after all of its domain associations are trashed; an active association in another domain preserves the post and its history.
- Web comment submission now verifies that the post is actually associated with the supplied domain and that a reply's parent comment belongs to the same post.
- The Livewire revision-diff component independently checks post-management authorization, rather than relying only on the authenticated route.
- API comment creation and updates now reject parent comments belonging to another post.
- The API domain-grants controller now resolves a domain by its public `domainId` identifier rather than incorrectly treating that value as the model's numeric primary key.

Behavior-driven coverage:
- `tests/Feature/Group/GroupAuthorizationTest.php`: outsider denial, owner access, administrator access with the configured admin-rights flag enabled, pending-only approval, and blocked-member leave denial.
- `tests/Feature/Post/PostAuthorizationIntegrationTest.php`: post editor/update/trash owner boundaries, domain write permission for creation, preservation of posts with active associations, revision-diff privacy, cross-domain comment rejection, and same-post reply-parent validation.
- `tests/Feature/Api/ApiAuthorizationBoundaryTest.php`: domain-grant owner isolation and API comment parent validation on both create and update.
- `tests/Unit/Http/Controllers/Post/PostControllerTest.php` fixtures now create the corresponding post/domain association, matching the real schema relationship.

The application suite completed with **419 passing tests and 1,250 assertions**. MySQL 8.4, PostgreSQL 17, frontend tests/build, 3 Playwright tests, and SPDX compliance all passed as recorded above.

This is a focused authorization-boundary remediation, not a claim that every controller or every authorization path in the application has been exhaustively verified. The next audit pass should continue through remaining domain, file-library, and API edge cases.


## File and attachment authorization audit — 15 December 2026

The file-access audit found that protected downloads accepted a caller-supplied post ID and domain ID but did not first verify that the post had an active association with that domain. This allowed an authorized post author (or another user with suitable rights) to pair a real attachment with an unrelated domain/post context.

Remediation on dev-4:
- `RightsService::checkFileAccess()` now requires a numeric post ID and an active `domain_post_ids` association matching both the post and requested domain before applying author, administrator, membership, or numeric-right overrides.
- Trashed post/domain associations cannot authorize protected downloads.
- Existing exact-path attachment registration checks and private-storage root/traversal checks remain in place.
- Upload metadata persistence failures now clean up newly created private files for both web and API upload flows.
- Web upload cleanup preserves an already-existing content-addressed file when a duplicate upload fails the unique metadata constraint.
- API upload cleanup removes the newly generated UUID file when its metadata row cannot be persisted.
- File-library listing and latest-upload processing remain scoped to the authenticated user.

Behavior-driven coverage:
- `tests/Feature/ProtectedFileAccessSecurityTest.php`: unregistered files, owner access, basename/path confusion, traversal rejection, unrelated post/domain denial, active association access, and trashed association denial.
- `tests/Feature/FileLibrarySecurityIntegrationTest.php`: authentication requirements, owner-only file listing, per-user latest-upload isolation, web/API upload cleanup after metadata failure, and preservation of existing content-addressed files after duplicate-upload failure.
- `tests/Feature/Api/FileApiSecurityIntegrationTest.php`: API upload validation, private storage metadata, per-user listing, owner-versus-other-user download authorization, and owner-versus-other-user deletion behavior.

Latest verified result: **431 PHPUnit tests passed with 1,289 assertions**, plus frontend unit/build/browser tests, MySQL 8.4, PostgreSQL 17, and SPDX compliance (workflow links above).

Scope note: this audit validates the protected-download post/domain context and ownership boundaries. It does not yet implement or prove a persistent attachment-to-post-content relationship; that would require an explicit data-model decision because the current upload metadata table stores uploader/path metadata, not a post association.


## Profile and messaging authorization audit — 15 December 2026

The next authorization pass reviewed profile updates and the API direct-message/notification endpoints.

### Profile update validation

The profile controller previously assigned `alias_name` directly from unvalidated request input, while `ProfileUpdateRequest` validated only the name and email. This allowed malformed or overlong alias values to bypass request validation, and an omitted alias field could silently clear the stored alias.

Remediation on dev-4:
- Added required string validation for `alias_name`, with a 255-character maximum matching the profile field's supported length.
- The controller now persists only `$request->validated()` fields; it no longer assigns the raw request value separately.
- Unvalidated privilege fields such as `role` are not included in the validated update payload.
- Existing email-change behavior is preserved: changing the email clears the email-verification timestamp.
- Removed an unnecessary controller debug log.

Coverage:
- `tests/Feature/ProfileUpdateSecurityTest.php`: valid alias updates, rejection of non-string and overlong values, required alias behavior, and protection against a crafted role change.
- `tests/Unit/Http/Requests/ProfileUpdateRequestTest.php`: updated valid fixtures and explicit alias validation cases.

### API message ownership and metadata

The direct-message controller was reviewed together with the notification controller and API scope routes. Its existing sender/recipient filters and scope separation are now covered by integration tests:
- Message list and detail access is restricted to the sender or recipient.
- Only the recipient can mark a direct message as read.
- Only the sender or an administrator can delete a direct message; recipient and unrelated non-admin attempts return not found.
- Sender identity, handled state, message type, and destination-domain metadata are assigned server-side and cannot be forged through extra request fields.
- Read and write routes continue to require their respective `messages.read` and `messages.write` scopes.

Coverage:
- `tests/Feature/Api/MessageAuthorizationIntegrationTest.php`: four end-to-end ownership and metadata-boundary tests.

### Verified CI

Latest code/test commit: `36f40f21ead121c53be7a2ebbbb65e639e15ef1a`.

- Application test suite: **440 PHPUnit tests passed, 1,329 assertions**; PHP syntax, generated-test quality guard, route registration, and installer wizard checks passed.
- Frontend: unit tests, production asset build, and **3 Playwright browser tests** passed.
- Database installer compatibility: complete installation/schema checks passed on **MySQL 8.4** and **PostgreSQL 17**.
- SPDX header compliance passed.

Workflow evidence:
- [Application test suite run 49492060822](https://github.com/yvsoucom/yvsou-cms/actions/runs/49492060822)
- [Database compatibility run 49492060797](https://github.com/yvsoucom/yvsou-cms/actions/runs/49492060797)
- [SPDX compliance run 49492060877](https://github.com/yvsoucom/yvsou-cms/actions/runs/49492060877)

This pass improves validation and verifies API message ownership boundaries. It does not claim that every profile display surface, notification producer, or messaging policy (such as user blocking/preferences) has been exhaustively audited.


## User privacy, notification ownership, and messaging abuse audit — 15 December 2026

### API user-profile privacy

The API user controller previously returned Eloquent user models directly. Although the current model hides the password and remember token, returning the whole model makes future user-table attributes visible by default unless each new field is remembered in the model's hidden list.

Remediation on dev-4:
- API user representations now use an explicit allowlist: id, name, alias_name, email, email_verified_at, role, created_at, and updated_at.
- The allowlist is applied consistently to user listing, profile detail, current-user, registration, login, create, and update responses.
- User listing and reading another user's profile remain administrator-only.
- Non-administrators can read their own profile only; API profile updates cannot change their email or role.
- The allowlist prevents future model attributes (including credentials or newly added private fields) from being serialized by default.

Coverage:
- `tests/Feature/Api/UserPrivacyIntegrationTest.php`: self-versus-other profile access, admin listing/detail access, secret-field omission, non-admin role/email update attempts, and current-user response serialization.

### Notification ownership

The API notification endpoints were checked separately from direct-message endpoints:
- Unread notification lists and counts are filtered to the authenticated recipient.
- Mark-as-read resolves a notification only when its `to_userid` matches the authenticated user.
- An unrelated user receives not found and cannot change the notification's read state.
- The API notification endpoints currently represent unread direct-user messages (`cast_type = 0)); domain broadcasts (`cast_type = 1)) are a separate group-message feed.

Coverage:
- `tests/Feature/Api/NotificationAuthorizationIntegrationTest.php`: recipient-scoped list/count and recipient-only mark-read behavior.

### Group messaging abuse controls

The group-manager middleware already protected group messaging routes, but the direct group-message handler did not verify that submitted recipient IDs belonged to the selected group. A manager could therefore target blocked, pending, or unrelated accounts by crafting the POST payload.

Remediation on dev-4:
- Group-originated direct messages now require a non-empty array of 1–100 distinct, existing user IDs.
- Every recipient must have an active (`checked = 0`) membership in the same group. Blocked (`checked = 1`), pending (`checked = 2`), and non-member users are rejected before any message rows are created.
- Group message content is validated as a string with a 60,000-character maximum.
- Group broadcasts and selected-recipient message submissions are limited to **5 requests per authenticated manager per minute**.
- The API's separate one-to-one message creation endpoint retains its existing **30 requests per minute** throttle and server-controlled sender/recipient metadata.

Coverage:
- `tests/Feature/Group/GroupMessageSecurityTest.php`: rejection of blocked/pending/non-member recipients, successful delivery to active members, duplicate recipient and oversized-content validation, and the group-broadcast rate limit.
- Existing `tests/Feature/Api/MessageAuthorizationIntegrationTest.php`: sender/recipient visibility, recipient-only read, sender deletion (with administrator moderation override), and server-controlled message metadata.
- Existing notification integration coverage verifies recipient-only notification access and state changes.

### Remaining policy boundary

The membership block is group-specific; the current data model does not provide a global user-to-user block or mute relationship. The API's one-to-one direct-message endpoint therefore remains available between registered users subject to its 30/minute per-user throttle. This audit does not invent a global blocking policy or migration. If global user blocking is required, it needs a product-level policy decision and persistent relationship model.

### Verified CI

Latest code/test commit: `29bb0543960dc793aa273c4614d26f0e0ad19beb`.

- Application test suite: **450 PHPUnit tests passed, 1,384 assertions**; PHP syntax and generated-test quality guard passed.
- Frontend unit tests and production build passed; **3 Playwright browser tests** passed.
- Database installer compatibility passed on **MySQL 8.4** and **PostgreSQL 17**.
- SPDX header compliance passed.

Workflow evidence:
- [Application test suite run 49493616890](https://github.com/yvsoucom/yvsou-cms/actions/runs/49493616890)
- [Database compatibility run 49493616773](https://github.com/yvsoucom/yvsou-cms/actions/runs/49493616773)
- [SPDX compliance run 49493616957](https://github.com/yvsoucom/yvsou-cms/actions/runs/49493616957)

## API domain identity, lifecycle, and upload-abuse audit — 15 December 2026

### Domain identifier consistency and lifecycle protection

The public API contract exposes domain identifiers as strings (the `domainid` field), and the domain list returns that value. The domain detail/update/delete controller methods were instead using Eloquent's numeric `id` primary key. As a result, a client following the documented contract could list a domain but could not reliably retrieve or update it using the returned public identifier.

Remediation on dev-4:
- Domain detail, update, and trash operations now resolve records by `domainid`, consistently with the API paths and domain list.
- Domain creation always assigns the authenticated user as owner and forces the primary owner type (`m_type = c`) and active lifecycle state (`bTrash = false`).
- The create request no longer accepts `bTrash`.
- Domain updates no longer accept `m_type` or `bTrash`; the owner can still update the supported rights and visibility fields.
- Domain trashing remains an explicit owner/administrator-controlled DELETE operation.

Coverage:
- `tests/Feature/Api/DomainApiBoundaryIntegrationTest.php`: list-to-detail identifier resolution, owner update by public domain ID, rejection of caller-supplied internal type/trash state, non-owner update/trash denial, and server-controlled state during creation.

### File-upload abuse control

The API accepted private uploads up to 20 MiB but did not have an upload-specific request limit. A token with `files.write` could therefore submit repeated large uploads without a route-level bound.

Remediation on dev-4:
- `POST /api/v1/files` is now limited to **5 requests per minute per authenticated token owner**.
- Existing private storage, MIME/extension validation, 20 MiB per-file limit, owner-only listing/download/deletion, and metadata-failure cleanup remain in place.
- The OpenAPI contract documents HTTP 429 for an exceeded upload limit.

Coverage:
- `tests/Feature/Api/FileApiSecurityIntegrationTest.php`: added an integration test that verifies five uploads succeed, the sixth is rejected with HTTP 429, and no sixth metadata row is created.

### Throttling policy boundary

The API already has dedicated limits for registration (5/minute), login (10/minute), and direct messages (30/minute); group-originated web messaging is limited to 5/minute. File uploads now have their own 5/minute per-user limit. This pass did not impose an arbitrary blanket rate limit on all API routes: a global budget should be selected with expected client traffic and deployment topology in mind. Other API routes should continue to be assessed for endpoint-specific resource cost and abuse risk.

### Verified CI

Code/test commit: `a9221826e129b85b6b76cfb47581538fb59ef676` on `dev-4`.

- Application suite: **455 PHPUnit tests passed, 1,405 assertions**. PHP syntax, generated-test quality guard, and route registration checks passed.
- Frontend: unit tests and production asset build passed; **3 Playwright browser tests** passed.
- Database installer compatibility: complete installer and schema checks passed on **MySQL 8.4** and **PostgreSQL 17**.
- SPDX header compliance passed.

Workflow evidence:
- [Application test suite run 49496011215](https://github.com/yvsoucom/yvsou-cms/actions/runs/49496011215)
- [Database compatibility run 49496011345](https://github.com/yvsoucom/yvsou-cms/actions/runs/49496011345)
- [SPDX compliance run 49496011241](https://github.com/yvsoucom/yvsou-cms/actions/runs/49496011241)

The application run's logs explicitly show the upload rate-limit integration test passing, along with the domain identifier and lifecycle boundary tests. These results verify the tested paths; they do not imply that every API endpoint has a global rate limit or exhaustive authorization coverage.

## API resource ownership, post/domain association, and account lifecycle audit — 15 December 2026

### DemoTask resource policy

The DemoTask API is intentionally a shared demo resource:
- Reads are public.
- Writes require a bearer token with `demo.tasks.write`.
- The table's nullable `created_by` field is attribution metadata, not a private-resource ownership boundary. Its migration uses `nullOnDelete()`, consistent with retaining shared demo records when their creator account is removed.

This pass preserves the shared-resource contract. It does not introduce creator-only update/delete restrictions without an explicit product-policy change.

### Post creation and domain association

The API post-creation path previously created only a `domain_posts` row. Unlike the CMS web flow, it did not create the required `domain_post_ids` association. Since normal post visibility and group navigation depend on that association, API-created posts could be orphaned from the domain content model.

Remediation on dev-4:
- `groupid` is now required and must identify an existing domain.
- A post can be created only in an active primary domain where the authenticated user has `WRITEDIR`; private-domain membership/grant visibility is checked independently so a permissive numeric right cannot bypass a private-domain boundary.
- The post row and `domain_post_ids` association are written in one database transaction.
- Author, revised author, client IP, date, checksum, and initial published state are server-controlled.
- HTML is purified on create and update; content checksum is recalculated on update.
- API post update no longer accepts `post_status`, preventing the generic `posts.write` scope from bypassing moderation/trash lifecycle controls.
- Rights fields, when supplied, must use the five hexadecimal permission digits consumed by the rights service.

Coverage:
- `tests/Feature/Api/PostApiDomainAssociationIntegrationTest.php`: authorized creation and association, private-domain outsider denial, missing/insufficient domain write permission, server-controlled author/status, and HTML sanitization/checksum behavior.

### Account lifecycle and ownership integrity

Findings and remediation:
- API token rows have a user foreign key with cascade deletion; DemoTask creator attribution is nulled on user deletion; booking requester rows cascade on deletion.
- Legacy `domain_names` membership and `domain_grant_users` direct-grant tables do not declare user foreign keys. User deletion now removes those access relationships in the same transaction, explicitly revokes API tokens, then deletes the account.
- Deleting an account that owns any `domain_managers` row is rejected with HTTP 409. Ownership must be transferred or the owned domain removed first; the API does not silently orphan domain ownership.
- The last administrator cannot demote their own account through the API (HTTP 409).
- Authored posts, comments, revisions, and other historical content are not deleted as a side effect of account deletion. This preserves content and attribution records; broader anonymization/retention policy remains a separate product decision.

Coverage:
- `tests/Feature/Api/UserAccountLifecycleIntegrationTest.php`: credential revocation and access-row cleanup, domain-owner deletion denial, and last-administrator demotion protection.

### Verified CI

Code/test commit: `b4eea4a6a5d241393e180bb2a153fa1569c24407` on `dev-4`.

- **462 PHPUnit tests passed, 1,442 assertions**.
- PHP syntax scan, generated-test quality guard, and Laravel route registration passed.
- Frontend unit tests: **3 passed**.
- Production asset build passed.
- Playwright browser tests: **3 passed**.
- Complete installer and schema compatibility passed on **MySQL 8.4**.
- Complete installer and schema compatibility passed on **PostgreSQL 17**.
- SPDX header compliance passed.

Workflow evidence for the code/test commit:
- [Application test suite run 49498716000](https://github.com/yvsoucom/yvsou-cms/actions/runs/49498716000)
- [Database installer compatibility run 49498715974](https://github.com/yvsoucom/yvsou-cms/actions/runs/49498715974)
- [SPDX compliance run 49498715979](https://github.com/yvsoucom/yvsou-cms/actions/runs/49498715979)

The initial application run on the preceding commit exposed an incorrect test fixture assumption: domain permission columns default to 255, so the owner retained write permission in the intended negative test. The fixture was corrected to explicitly set all permission columns to zero except the tested right. The rerun above passed all 462 tests, including the new domain-association and account-lifecycle integration tests.
