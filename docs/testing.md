## Booking request cancellation and rejection — 19 December 2026

- Added shared transactional `BookingService::cancelRequest()` and `rejectRequest()` operations.
- A requester may cancel only their own pending request; only the current post owner may reject a pending request.
- Both operations lock the post row before the booking row and recheck actor ownership and current booking status under lock.
- Web routes: `PATCH /book/bookings/{booking}/cancel` and `/reject`.
- API routes: `PATCH /api/v1/bookings/{booking}/cancel` and `/reject`, requiring `bookings.write`.
- Requests in `relay`, `cancelled`, or `rejected` cannot be transitioned by these endpoints. Cancellation enables immediate reapplication; rejection starts the seven-day cooldown already enforced during request creation.
- Added Web and API feature coverage for allowed actions, forbidden actors, and invalid-state conflicts. CI is required to validate this change batch.

## Cross-interface comments, domain deletion and shared mutation services — 19 December 2026

### 1. API and Web comment lifecycle

- Added `PostCommentService` as the shared transaction boundary for comment creation, update, deletion and moderation.
- Both Web and API creation now lock the parent post, recheck active association/access, validate same-post reply parents, sanitize HTML, bind the latest committed post revision, and create comments as pending.
- Web notifications remain transport-specific and are dispatched only after the shared transaction commits.
- API comment update/delete now use the same post-first lock order. The comment author or post owner/configured administrator may manage the comment.
- Web moderation and the new API endpoints `PATCH /api/v1/comments/{id}/approve` and `/reject` share the same moderation transaction. Only pending comments may transition; repeated moderation returns HTTP 409.
- `PostAccessService::canCommentInDomain` now uses the same published-post, read-access and comment-right checks as API comment creation.

### 2. Permanent domain deletion and concurrent post mutations

- Added `DomainLifecycleService` and routed both Web and API domain trash, restore and permanent deletion through it. Owner/admin authorization and lifecycle-state checks now run under the selected domain row lock.
- Permanent subtree deletion locks domain rows root-to-leaf, then locks all associated post rows in ascending ID order, then locks/removes association rows. It rechecks every descendant's trash state under lock.
- Web and API post creation now lock the active domain path before inserting a post association. Copy/move operations lock source and destination domain paths before locking the post and association rows, and recheck destination write permission and post-management authority under those locks.
- Shared posts and their comments/revisions are retained when any association outside the deleted subtree remains. Orphaned posts and their dependent comments/revisions are removed in the same transaction.
- Extended the independent-process database harness to race permanent domain deletion against an API post edit and verify that no orphaned post or association remains.

### 3. Shared mutation services

- Added `PostCreationService` as the shared Web/API post creation transaction, including active-domain-path locking and destination write-policy revalidation.
- Booking uploads now use domain-path → post → association → booking locking. Permanent deletion removes booking records for orphaned posts and deletes their private upload files after commit; the contention harness races a provider upload against subtree deletion.
- Added `PostMutationService` for transaction-guarded post, association and ordered batch-post row locks.
- Web post edits, revision restores, trash/untrash, permanent deletion and language changes now use the shared post/association lock primitives.
- API post updates/deletes, comment operations, post association copy/move and domain subtree cleanup use the same post-row locking service.
- `PostAccessService::canManagePost` is the common post-owner/configured-administrator policy used by Web and API controllers.
- The concurrency workflow now watches the shared access/mutation services, comment/domain lifecycle controllers, route definitions, tests and independent-process harness. MySQL 8.4 and PostgreSQL 17 remain the authoritative row-lock integration targets; SQLite is used for functional tests, not as a substitute for row-lock verification.

## Final CI verification — 19 December 2026

Verified the final implementation at `dev-4`, commit `8abf5a8216115038ef6d323d71edeaba2fd90758`:

- Full PHPUnit suite: **718 passed, 2,692 assertions**.
- Targeted cross-interface lifecycle regression tests: passed.
- Frontend Vitest: **3 passed**.
- Playwright browser suite: **33 passed**.
- Vite production build: passed.
- Installer wizard compatibility check: passed.
- Independent-process database contention: **MySQL 8.4 passed** and **PostgreSQL 17 passed**, including API post edit/domain deletion and booking upload/domain subtree deletion races.
- SPDX header compliance: passed.

Workflow runs:
- [Application test suite](https://github.com/yvsoucom/yvsou-cms/actions/runs/50388849668)
- [Database concurrency integration](https://github.com/yvsoucom/yvsou-cms/actions/runs/50388849602)
- [SPDX Header Compliance](https://github.com/yvsoucom/yvsou-cms/actions/runs/50388849679)

## Backend concurrency audit continuation — 18 December 2026

### Findings and remediation

The cross-interface review found that post mutation paths did not all share the same concurrency guarantees:

- Web comment creation read the latest revision without locking the post. It now locks the post row, records the latest committed revision in a transaction, and sends notifications only after commit. The active post/domain association and parent-comment relationship are rechecked under the lock.
- New web-created posts did not initialize `updated_at`. Because the editor uses that value for optimistic concurrency, new posts could fail to save through the browser editor. Creation now initializes the timestamp, and the regression suite checks it.
- API post update and deletion previously wrote without the web editor's post-row lock. Both operations now lock and recheck ownership before mutation.
- API updates accept optional `expected_updated_at`. Clients that submit the timestamp returned by the API receive HTTP 409 when the post has changed; clients omitting it retain backward-compatible behavior.
- Comment submission now rechecks that the post/domain association is still active after acquiring the post lock, preventing a comment from being attached through an association trashed while the request was waiting.

### Parallel contention coverage

`scripts/test-db-concurrency.php` now uses independent PHP processes and separate API tokens to test:

- Duplicate concurrent membership joins and grant creation.
- Concurrent token revocation.
- Duplicate post copy and move operations, including conflicting destinations.
- Two API edits against the same post version: exactly one succeeds and the other receives HTTP 409.
- API edit/delete contention: the final post lifecycle state remains trashed regardless of lock acquisition order.

The database concurrency workflow now runs automatically on `dev-4` when the concurrency-sensitive controllers, services, harness, or workflow change. It tests MySQL 8.4 and PostgreSQL 17 rather than relying on SQLite to simulate row locks.

### Verified CI

Verified code and tests at commit `794f8fe394027ff42d01a075100a28996e50622c` on `dev-4`:

- **700 PHPUnit tests passed, 2,591 assertions.**
- Frontend unit tests: **3 passed**; production asset build passed.
- Playwright browser tests: **33 passed**.
- Independent-process concurrency checks passed on **MySQL 8.4** and **PostgreSQL 17**.
- SPDX header compliance passed.

Workflow evidence:
- [Application test suite run 50326367319](https://github.com/yvsoucom/yvsou-cms/actions/runs/50326367319)
- [Database concurrency integration run 50326367288](https://github.com/yvsoucom/yvsou-cms/actions/runs/50326367288)
- [SPDX compliance run 50326367334](https://github.com/yvsoucom/yvsou-cms/actions/runs/50326367334)


## Canonical domain titles and optional translations — 16 December 2026

### Data model and validation

The domain dictionary now stores the mandatory original title, original language, and original description. The localized tree table stores only translations; a language without a translation has no row. Changing the interface language does not change the dictionary ID or original language.

- New domain creation requires a non-empty title in the current interface language. Other language titles and descriptions are optional.
- Editing the original language updates the canonical dictionary record. Editing another language inserts or updates a translation row for the same dictionary ID.
- Display lookup uses the requested-language translation when present and otherwise falls back to the domain's original title. Domain search is language-aware: it searches non-empty translations for the active browser language first, then searches canonical original titles only for domains without a translation in that language. This mirrors the title actually displayed to the user and keeps translation matches ahead of fallback matches.
- A title is unique within its language across canonical titles and translations. The current domain ID is excluded when editing, so saving an unchanged title is valid. Identical text in different languages is allowed.
- `domain_title_registry` maintains a database unique constraint on language plus normalized title. The domain service checks both source tables and writes the registry in the same transaction.
- The migration selects the configured default-language title for existing records when available, otherwise the first non-empty localized title. It preserves other non-empty translations. It stops before schema changes if a dictionary has no usable title, if orphan translation rows exist, if a description has no title, or if a same-language duplicate exists.
- Empty-title rows are not retained as translations. The migration restores canonical rows to the legacy translation table on rollback.

Coverage added:
- `DomainServiceFirstTitleTest`: canonical title lookup.
- `DomainServiceUpdateTreeTest`: canonical edits, adding missing translations, cross-table duplicate rejection, cross-language allowance, unchanged-title saves, and missing dictionaries.
- `DomainServiceCreateTreeTest`: required original title, omission of empty translations, and duplicate rejection on creation.
- `SearchServiceDomainTitleTest`: active-language translation priority, canonical fallback for untranslated domains, and exclusion of hidden original titles when a translation exists.

### Verified CI

Code and tests were verified at commit `f79cdbfdb6235a483dcd88440ee150cc00a828ad` on `dev-4`:

- **588 PHPUnit tests passed, 2,031 assertions**.
- PHP syntax scan, generated-test quality guard, and Laravel route registration passed.
- Frontend unit tests and production asset build passed.
- Playwright browser tests: **15 passed**.
- Complete installer and schema/index/key compatibility passed on **MySQL 8.4** and **PostgreSQL 17**.
- SPDX header compliance passed.

Workflow evidence:
- [Application test suite run 49688791091](https://github.com/yvsoucom/yvsou-cms/actions/runs/49688791091)
- [Database installer compatibility run 49688791215](https://github.com/yvsoucom/yvsou-cms/actions/runs/49688791215)
- [SPDX compliance run 49688791082](https://github.com/yvsoucom/yvsou-cms/actions/runs/49688791082)

The documentation-only update follows the verified code/test commit; the cited workflows tested the implementation and tests at the code/test commit above.



## API domain trash lifecycle and grant-target audit — 15 December 2026

### Findings and remediation

The API's domain trash operation marked a domain inactive, and public listing/detail and post authorization already treated trashed domains as unavailable. A follow-up audit found that several owner-scoped API operations still resolved the trashed domain without checking its lifecycle state. Consequently, an owner could continue reading or mutating its membership and permission-grant records after trashing the domain; the domain update endpoint could also still change ordinary settings on a trashed domain.

Remediation on dev-4:
- Domain update and repeated trash operations now resolve only active domains; trashed domains return HTTP 404.
- Domain membership administration (member/request lists, approval, and removal) now rejects trashed domains with HTTP 404.
- Domain grant list/create/delete operations now reject trashed or non-primary source domains with HTTP 404.
- A group grant target must itself be an active primary domain; trashed and non-primary targets fail validation with HTTP 422.
- Existing member and grant rows are retained when a domain is trashed. This is a lifecycle visibility/control boundary, not a destructive cleanup operation.
- The OpenAPI document now describes the 404 lifecycle responses and 422 validation response for invalid group grant targets.

Coverage:
- `tests/Feature/Api/DomainTrashLifecycleApiSecurityTest.php`: verifies trashed-domain denial across membership, grant, update, and trash endpoints; verifies retained membership/grant rows; and verifies that group grants cannot target trashed or non-primary domains.

Code/test commit: `2e30ecad7237d737c73b30ab23ded6a78b49eb13` on `dev-4`.

### Verified CI

The verified workflow head includes this code/test change and the following documentation update: `bc3de719e1aacdc56ce5113425b5a232fee5e573` on `dev-4`.

- **464 PHPUnit tests passed, 1,459 assertions**, including both tests in `DomainTrashLifecycleApiSecurityTest`.
- PHP syntax scan, generated-test quality guard, and Laravel route registration passed.
- Frontend unit tests: **3 passed**; production asset build passed.
- Playwright browser tests: **3 passed**.
- Complete installer and schema compatibility passed on **MySQL 8.4** and **PostgreSQL 17**.
- SPDX header compliance passed.

Workflow evidence:
- [Application test suite run 49500253924](https://github.com/yvsoucom/yvsou-cms/actions/runs/49500253924)
- [Database installer compatibility run 49500253802](https://github.com/yvsoucom/yvsou-cms/actions/runs/49500253802)
- [SPDX compliance run 49500253797](https://github.com/yvsoucom/yvsou-cms/actions/runs/49500253797)

The earlier workflow attempt on the isolated code/test commit was cancelled when the documentation commit superseded it; the successful runs above tested the final combined branch head.


## API comment mass-assignment and content-sanitization audit — 15 December 2026

### Findings and remediation

The API comment request rules accepted `post_version` during updates even though this is revision metadata, and the `DomainComment` model marks that field mass assignable. The API also persisted comment HTML without applying the HTMLPurifier policy already used for API posts. The Blade comment partial escapes comment content, but API clients may consume the returned content in HTML contexts; sanitization at the API write boundary is therefore required.

Remediation on `dev-4`:
- Removed `post_version`, author identity, and moderation state from the writable comment request contracts.
- Added a 60,000-character limit to comment updates, matching creation.
- HTMLPurifier now sanitizes comment content on both create and update.
- A comment cannot be assigned as its own parent; parent comments must belong to the same post.
- Server explicitly sets the author ID, pending moderation state (`comment_approved=0`), timestamp, and source IP on creation. This is explicit because the legacy schema default is permissive (`1`), not pending.

Coverage:
- `tests/Feature/Api/CommentApiMassAssignmentSecurityTest.php` verifies sanitized create/update, server-controlled author/moderation metadata, ignored `post_version` input, and self-parent rejection.

Code/test commit: `b20fc7f7dd013306743fd75538672f54d5f1faf4`.
OpenAPI contract update: `f08354628e5e81459eff5fe84240d554d929b4a3`.

CI evidence is recorded in the verified section below.


### Verified CI for comment API security changes

The final code/test revision was verified at commit `566fe2ed66b38fa39d0f07dbb05058ccfefea880`; the CI workflow head also included the OpenAPI and testing-documentation updates at `468591c1e8a1c3580e1af02323ecc9cf478d36cd` on `dev-4`.

- **467 PHPUnit tests passed, 1,473 assertions.** The new comment API security test class passed all three tests.
- PHP syntax scan, generated-test quality guard, Laravel route registration, and complete installer wizard passed.
- Frontend unit tests: **3 passed**; production asset build passed; Playwright browser tests: **3 passed**.
- Complete installer and schema compatibility passed on **MySQL 8.4** and **PostgreSQL 17**.
- SPDX header compliance passed.

Workflow evidence:
- [Application test suite run 49502182360](https://github.com/yvsoucom/yvsou-cms/actions/runs/49502182360)
- [Database installer compatibility run 49502182364](https://github.com/yvsoucom/yvsou-cms/actions/runs/49502182364)
- [SPDX compliance run 49502182379](https://github.com/yvsoucom/yvsou-cms/actions/runs/49502182379)

The earlier run `49501858170` exposed the legacy database default that marks comments approved; the API was changed to explicitly set pending moderation and the corrected run above passed. The earlier failure was fixed before the verified revision.

## API file authorization and registration validation coverage — 15 December 2026

### Coverage additions

The next coverage-gap pass found that API file tests exercised owner and non-owner access but did not execute the explicit administrator override in the download/delete authorization checks. They also did not cover a metadata record whose stored file content is missing. Registration tests covered duplicate email and password confirmation but did not directly assert malformed email and minimum-password-length rejection.

Added coverage on `dev-4`:

- `FileApiSecurityIntegrationTest`: an administrator with the required token scopes can download and delete another user's file; deletion removes both metadata and private content.
- `FileApiSecurityIntegrationTest`: downloading an attachment whose metadata exists but whose stored content is missing returns HTTP 404 and retains the metadata row.
- `RegistrationTest`: malformed email addresses are rejected without creating an account.
- `RegistrationTest`: passwords shorter than Laravel's configured default minimum are rejected without creating an account.

No application behavior was changed in this pass; these are regression tests for existing authorization and validation contracts.

Commits:
- `034506c6ed5c4379d7be00d6307ca6170bcb8f5f` — API file administrator and missing-content coverage.
- `f91119a96f5f5d92e2f30eda699c4a235bd26066` — registration validation coverage.

### Verified CI

The final test commit `f91119a96f5f5d92e2f30eda699c4a235bd26066` passed:

- **471 PHPUnit tests, 1,494 assertions**.
- PHP syntax scan, generated-test quality guard, and Laravel route registration.
- Frontend unit tests and production asset build.
- Playwright browser tests: **3 passed**.

Workflow evidence:
- [Application test suite run 49503092040](https://github.com/yvsoucom/yvsou-cms/actions/runs/49503092040)

The preceding branch head `23f661225030cd484403375d8afc4cdcad99818b` also passed the complete installer compatibility workflow on **MySQL 8.4** and **PostgreSQL 17** (run `49502532003`). This pass changed tests only; no installer or database implementation was modified.

## API validation, privilege-boundary, and filename-safety audit — 15 December 2026

### Findings and changes

- API file upload stored the client filename after POSIX-only `basename()`. Windows-style backslash path components could therefore remain in persisted download metadata. Added a shared filename normalizer that treats both slash styles as path separators, strips control bytes, and uses a safe fallback for empty names. The same normalizer is applied when generating download response filenames, protecting older metadata too.
- API registration and administrator user creation accept a `role` field in request validation, but the controller deliberately passes only name, alias, email and password to the user service. Added regression coverage proving a caller-supplied `admin` role is ignored and the server/database default remains unchanged.
- Added API registration validation tests for malformed email and too-short passwords.
- Expanded the OpenAPI 3.1 document with explicit request schemas for registration, comments, domain creation, administrator user creation and direct messages. Documented that role/ownership/moderation fields are server-controlled and corrected the file endpoint descriptions to reflect administrator access.
- Replaced legacy `nullable: true` schema annotations with JSON Schema 3.1 union types in the updated contracts.
- Added contract tests that ensure key OpenAPI request schemas and validation bounds remain present.

### Verification

The final tested commit `e736cc1432843c7f7d394d9aa9e24d49640bd9ff` passed:

- **475 PHPUnit tests, 1,542 assertions**.
- PHP syntax scan, generated-test guard, and route registration.
- Frontend unit tests and production asset build.
- Playwright browser tests: **3 passed**.
- Complete web installation on **MySQL 8.4** and **PostgreSQL 17**.
- SPDX header compliance.

Workflow evidence:
- [Application test suite run 49504708685](https://github.com/yvsoucom/yvsou-cms/actions/runs/49504708685)
- [Database installer compatibility run 49504708664](https://github.com/yvsoucom/yvsou-cms/actions/runs/49504708664)
- [SPDX compliance run 49504708609](https://github.com/yvsoucom/yvsou-cms/actions/runs/49504708609)

No change was made to `main`.

### Additional messaging authorization and validation coverage

A follow-up review found that the message deletion controller intentionally permits an administrator with `messages.write` to delete any direct message, while the OpenAPI summary described sender-only deletion. The API contract now documents the administrator moderation override, and tests explicitly distinguish non-administrator sender-only deletion from administrator moderation.

Additional tests cover:
- Administrator deletion of another user's direct message.
- Rejection of self-directed messages.
- Rejection of nonexistent recipients.
- Rejection of message bodies exceeding 60,000 characters.

The OpenAPI contract test now asserts the self-delivery validation response. The final code commit `efdaea29058630e0a69daae028866bc117f228c1` passed **477 PHPUnit tests (1,555 assertions)**, 3 Playwright tests, MySQL 8.4 and PostgreSQL 17 installer workflows, and SPDX compliance.

- [Application test suite run 49505219687](https://github.com/yvsoucom/yvsou-cms/actions/runs/49505219687)
- [Database installer compatibility run 49505220091](https://github.com/yvsoucom/yvsou-cms/actions/runs/49505220091)
- [SPDX compliance run 49505219573](https://github.com/yvsoucom/yvsou-cms/actions/runs/49505219573)


## API token scope matrix and revocation audit — 15 December 2026

### Coverage additions

The API token review confirmed that route authorization depends on the declared scope middleware and that the same scope checks must apply to both protected writes and optional-token public reads. Existing tests covered selected token behaviors, but did not exercise the negative scope boundary across the major route groups in one integration test.

Added coverage on `dev-4`:

- `ApiTokenScopeMatrixTest` verifies that a token with only `users.read` is denied with HTTP 403 when it attempts token management, post read/write, comment write, domain write, domain permissions, domain membership, file read/write, message read/write, or user write operations.
- The matrix asserts the exact required scope returned by each route, so accidental middleware removal or scope-name drift becomes visible.
- A lifecycle test revokes the currently authenticated primary token and verifies that the same bearer credential receives HTTP 401 on its next request.
- Token-creation validation now explicitly rejects the wildcard scope (`*`) in addition to unknown, duplicate, empty and out-of-range scope payloads.

No application runtime code changed in this pass; the changes strengthen regression coverage for the existing route and token contracts.

Code/test commits:
- `9a90ace293773ab2f00d7fa2997b468383dd35c7` — initial scope matrix and self-revocation tests.
- `9793a16450230ce694d5fddd2fca510464a59613` — reject wildcard scope in token-creation validation tests.
- `83354fa875e59c5e0e0733297c38e04b6681538f` — ensure the test request helper forwards the bearer header.

### Verified CI

At commit `83354fa875e59c5e0e0733297c38e04b6681538f`:

- **479 PHPUnit tests passed, 1,585 assertions.**
- PHP syntax scan, generated-test quality guard, Laravel route registration and installer wizard passed.
- Frontend unit tests and production asset build passed.
- Playwright browser tests: **3 passed**.
- SPDX header compliance passed.
- Database installer compatibility subsequently completed successfully on **MySQL 8.4** and **PostgreSQL 17** ([run 49511249608](https://github.com/yvsoucom/yvsou-cms/actions/runs/49511249608)).

Workflow evidence:
- [Application test suite run 49510861348](https://github.com/yvsoucom/yvsou-cms/actions/runs/49510861348)
- [SPDX compliance run 49510861224](https://github.com/yvsoucom/yvsou-cms/actions/runs/49510861224)
- [Database installer compatibility run 49510861235](https://github.com/yvsoucom/yvsou-cms/actions/runs/49510861235)


## Domain transaction integrity and concurrency audit — 15 December 2026

### Findings and remediation

The transaction review identified two domain write paths using check-then-insert without serialization:

- Membership join first checked for an existing `domain_names` row and then inserted. The table already has a unique `(domainid, userid)` index, so concurrent requests could surface an avoidable unique-key exception rather than returning the existing membership state.
- Domain user/group grant creation checked for an existing grant and then inserted, while the grant tables have no composite unique index. Concurrent requests could therefore create duplicate grant rows.

Changes on `dev-4`:

- Membership join now runs inside a database transaction and locks the active parent domain row with `lockForUpdate()` before checking or creating the membership. The existing unique membership index remains the final integrity safeguard.
- Grant creation now validates the payload and then runs inside a transaction, locks the active primary domain row, rechecks ownership, and uses `firstOrCreate` while holding that parent-row lock. This serializes grant creation for the same domain without requiring a potentially disruptive uniqueness migration over legacy data.
- Domain ownership and active/trash state are checked under the same transaction lock used for grant creation, avoiding a check/write gap if the domain is concurrently trashed.

Coverage added in `tests/Feature/Api/DomainTransactionIntegrityTest.php`:

- Repeated public-domain join returns the existing membership and preserves exactly one membership row.
- Repeated private-domain join returns the existing pending request and preserves exactly one pending row.
- Repeated user-grant creation is idempotent and preserves exactly one grant.
- A simulated persistence failure after the grant insert executes causes the transaction to roll back; no grant row remains.

Code commits:
- `a209290c474d2d942f85ccaf583ad61f52e111e5` — serialize domain membership joins.
- `cfa07b4764bb674bc12ba8554c5b2535172fbadf` — serialize domain grant creation.
- `f104156d41b78c729534b261cb21b7503f983171` — transaction integrity and idempotency tests.

### Verified CI

At commit `f104156d41b78c729534b261cb21b7503f983171`:

- **483 PHPUnit tests passed, 1,600 assertions.**
- PHP syntax scan, generated-test quality guard, Laravel route registration, and installer wizard passed.
- Frontend unit tests: **3 passed**; production asset build passed.
- Playwright browser tests: **3 passed**.
- Complete installer and schema compatibility passed on **MySQL 8.4** and **PostgreSQL 17**.
- SPDX header compliance passed.

Workflow evidence:
- [Application test suite run 49517543585](https://github.com/yvsoucom/yvsou-cms/actions/runs/49517543585)
- [Database installer compatibility run 49517543612](https://github.com/yvsoucom/yvsou-cms/actions/runs/49517543612)
- [SPDX compliance run 49517544060](https://github.com/yvsoucom/yvsou-cms/actions/runs/49517544060)

Concurrency semantics were strengthened at the application transaction boundary and tested for idempotency and rollback. The CI suite does not currently launch simultaneous independent database sessions, so this pass does not claim to be a stress test of true parallel contention.


### Credential lifecycle and deletion rollback follow-up — 15 December 2026

Extended the transaction pass to cover account cleanup and retry-safe token revocation:

- `UserDeletionTransactionTest` verifies that deleting a user removes the user's membership and direct-grant relationships and removes their API-token records. The token table uses a user foreign-key cascade; the service also explicitly revokes credentials inside the deletion transaction before deleting the account.
- A simulated failure after the user-row delete executes verifies that the transaction restores the user, token record and active state, membership row, and direct-grant row.
- `ApiTokenSecurityIntegrationTest` now retries revocation of the same secondary token and verifies that the operation remains successful and the token stays revoked.
- Existing password-change token-revocation tests continue to cover credential invalidation when a password changes.

Additional test commit: `a5589255e55e57fea70322051435b670fe682c53`.
Corrected cascade expectation: `6a5e1cf3faf61e5414da1319db095d9dab679ba6`.
Idempotent revocation retry coverage: `11726601b25a44d634cc008e4036b9d487529d44`.

Verified CI at `11726601b25a44d634cc008e4036b9d487529d44`:

- **485 PHPUnit tests passed, 1,615 assertions.**
- Frontend unit tests: **3 passed**; production asset build passed.
- Playwright browser tests: **3 passed**.
- PHP syntax and route checks passed.
- Installer compatibility passed on **MySQL 8.4** and **PostgreSQL 17**.
- SPDX header compliance passed.

Workflow evidence:
- [Application test suite run 49518564673](https://github.com/yvsoucom/yvsou-cms/actions/runs/49518564673)
- [Database installer compatibility run 49518564619](https://github.com/yvsoucom/yvsou-cms/actions/runs/49518564619)
- [SPDX compliance run 49518564672](https://github.com/yvsoucom/yvsou-cms/actions/runs/49518564672)

Limit: these tests verify transaction rollback, duplicate/retry idempotency, and database locking strategy. They do not yet simulate simultaneous requests using independent database sessions; a dedicated parallel contention test requires a multi-connection test harness rather than SQLite's usual single-connection feature-test setup.


## Real parallel database contention harness — 15 December 2026

A dedicated integration workflow now exercises the API through multiple independent HTTP worker processes against real database services. This closes the previous evidence gap: the ordinary PHPUnit feature suite uses SQLite in-memory and its sequential requests do not establish behavior under simultaneous database contention.

Implementation on `dev-4`:

- `scripts/test-db-concurrency.php` seeds isolated domain/user/token fixtures in the selected database, starts a Laravel HTTP server configured with four PHP CLI server workers, and releases independent request processes from a shared barrier.
- Two simultaneous membership joins target the same (domain, user) pair. The harness asserts both requests succeed and exactly one membership row exists.
- Two simultaneous user-grant creations target the same (domain, user) pair. The harness asserts both requests succeed and exactly one grant row exists.
- Two simultaneous DELETE requests revoke the same secondary API token. The harness asserts both requests succeed, the persisted token remains revoked, and no scopes can be resolved from it.
- The test uses actual HTTP API routes and separate PHP worker processes. The web server's multiple workers handle requests concurrently, and each request uses its own database connection. This tests database row-lock contention rather than only repeating requests sequentially.
- `.github/workflows/database-concurrency.yml` runs the harness against MySQL 8.4 and PostgreSQL 17 as separate matrix entries. The job performs a fresh migration before creating test data.

Run locally only against a disposable MySQL or PostgreSQL database after setting the normal Laravel database environment variables and applying migrations:

```bash
php artisan migrate:fresh --force
touch storage/installed.lock
php scripts/test-db-concurrency.php
```

This harness deliberately does not run under SQLite. It does not claim that a request already authenticated before a revocation can be cancelled mid-flight; it verifies that concurrent revocation writes are retry-safe and that subsequent token resolution sees the revoked state.

Initial implementation commits:
- `fa0f1944d42e491080968d71bb1b66d444767b32` — add parallel API contention harness.
- `e1d5f00651e17086bc5988c06d4270d04195c335` — add MySQL/PostgreSQL concurrency workflow.
- `12b0801d458a043368870b77b786b147bf876d9e` — enable four PHP HTTP workers so requests can overlap.

Verified CI at commit `4539442bf639b08cfa314be8aba7857bf6ecc51a` on `dev-4`:

- The concurrency workflow passed on **MySQL 8.4** and **PostgreSQL 17**. Each database independently confirmed:
  - Concurrent membership joins returned HTTP **200 and 201**, leaving exactly one membership row.
  - Concurrent user-grant creation returned HTTP **201 and 201**, leaving exactly one grant row.
  - Concurrent token revocation returned HTTP **200 and 200**, leaving the token revoked and its scopes unavailable.
- The harness uses separate PHP request processes and four PHP CLI server workers, so the requests overlap while acquiring independent database connections.
- The CI setup now creates `storage/installed.lock` after migrations. Without this marker, Laravel correctly redirects API requests to the installer; the harness now reproduces the installed application state used by the existing browser-test job.
- Application test suite passed: **485 PHPUnit tests, 1,615 assertions**; PHP syntax, test-quality guard, route registration, frontend unit tests, production build, and Playwright browser tests all passed.
- Complete installer compatibility passed on MySQL 8.4 and PostgreSQL 17.
- SPDX header compliance passed.

Workflow evidence:
- [Database concurrency integration run 49521583686](https://github.com/yvsoucom/yvsou-cms/actions/runs/49521583686)
- [Application test suite run 49521583719](https://github.com/yvsoucom/yvsou-cms/actions/runs/49521583719)
- [Database installer compatibility run 49521583511](https://github.com/yvsoucom/yvsou-cms/actions/runs/49521583511)
- [SPDX compliance run 49521583501](https://github.com/yvsoucom/yvsou-cms/actions/runs/49521583501)


## Application-wide web/controller and browser coverage pass — 15 December 2026

### Booking workflow coverage

Expanded `tests/Feature/BookingWorkflowTest.php` from four to fourteen behavior-focused tests. The initial test called its requester an authenticated reader but used an administrator and did not associate the post with an active domain. The revised happy path uses an ordinary reader and a real public domain/post read-permission association.

Coverage now includes guest denial, private/unpublished post denial, requester and provider downloads, pending and missing file denial, booking-directory path enforcement, invalid and oversized upload validation, repeated fulfillment denial, requester/non-owner upload denial, and self-request denial. `BookingTest` continues to cover model relationships and mass-assignment fields.

The booking feature is currently exposed as authenticated HTTP endpoints; no dedicated booking Blade page or booking UI route exists. This pass therefore verifies the backend workflow and does not claim a human click-through booking UI test.

### Mail configuration and registration browser defect

Playwright registration exposed an application defect: when the `mail_settings` table existed without a configured sender, `AppServiceProvider` replaced Laravel's environment mail defaults with null values. The `Registered` event then failed while sending the verification notification, returning HTTP 500 and leaving a partially created account.

Fixed the provider to apply only non-empty database mail overrides, preserving the environment/config defaults for unset fields. Added regression coverage for empty database settings and partial database overrides in `MailSettingEncryptionTest`.

### Domain metadata editor authorization

The web `domainview.editdomain` route required authentication but did not enforce domain ownership/metadata-management rights before rendering the editor. It now rejects non-owners with HTTP 403. It also returns HTTP 404 when the requested localized domain entry does not exist, instead of allowing the Blade view to dereference a null result.

Added tests for non-owner denial, owner access and missing localized entries in `DomainEditAuthorizationTest`.

### Browser human-journey coverage

Expanded `tests/e2e/authentication.spec.js` from three to six Playwright tests:
- Registration through the browser form and arrival at the authenticated dashboard.
- Regular-user dashboard navigation does not expose administrator-only links; direct access to the administrator user center returns HTTP 403.
- Login form remains within a 390px mobile viewport without horizontal overflow.
- Keyboard traversal reaches the login fields, remember checkbox, recovery link and submit button in order.

The regular-user dashboard's administrator-only User Center link was hidden to align the UI with the existing route role restriction.

### Verified CI

At commit `c4ae479a208110a55f27d8a2e61b8d5e5a39c32c` on `dev-4`:

- **500 PHPUnit tests passed, 1,656 assertions.**
- Playwright browser tests: **6 passed**.
- Frontend unit tests: **3 passed**; production asset build passed.
- MySQL 8.4 and PostgreSQL 17 installer compatibility passed.
- MySQL 8.4 and PostgreSQL 17 independent-process concurrency integration passed.
- SPDX header compliance passed.

Evidence:
- [Application test suite run 49527056246](https://github.com/yvsoucom/yvsou-cms/actions/runs/49527056246)
- [Database installer compatibility run 49527056495](https://github.com/yvsoucom/yvsou-cms/actions/runs/49527056495)
- [Database concurrency integration run 49527056297](https://github.com/yvsoucom/yvsou-cms/actions/runs/49527056297)
- [SPDX compliance run 49527056252](https://github.com/yvsoucom/yvsou-cms/actions/runs/49527056252)

The application-wide audit remains in progress. See `docs/test-coverage-audit.md` for the route/controller inventory and remaining priorities.

## Web message-center controller and browser coverage — 15 December 2026

The message-center web route now has five behavior-focused HTTP feature tests in `tests/Feature/MessageCenterControllerTest.php`. They cover guest/global-broadcast visibility, current-language filtering, direct-message recipient isolation, active versus pending group membership, read-time persistence, and HTML escaping.

This pass found and fixed a direct-inbox filtering gap: the query now requires `cast_type = 0`, preventing a group-cast record carrying a recipient ID from appearing as a direct message. The mobile and desktop message views also render timestamps through escaped Blade interpolation rather than raw HTML output.

A Playwright browser test now opens `/message/index` and verifies that the message-center table renders in Chromium. The browser check is a page-rendering baseline, not yet a seeded end-to-end message delivery/read lifecycle.

Verified at commit `f31cbd9bc1dee3d2ff5b1330d32ce7bced9a73fe`:

- PHPUnit: **505 passed, 1,677 assertions**.
- Playwright: **7 passed**.
- Frontend unit tests: **3 passed**; production asset build passed.
- MySQL 8.4 and PostgreSQL 17 installer compatibility passed.
- MySQL 8.4 and PostgreSQL 17 independent-process concurrency integration passed.
- SPDX compliance passed.

CI:
- [Application suite](https://github.com/yvsoucom/yvsou-cms/actions/runs/49532726728)
- [Installer compatibility](https://github.com/yvsoucom/yvsou-cms/actions/runs/49532726693)
- [Database concurrency](https://github.com/yvsoucom/yvsou-cms/actions/runs/49532726633)
- [SPDX compliance](https://github.com/yvsoucom/yvsou-cms/actions/runs/49532726575)

## Administrator broadcasts and group-message creation — 15 December 2026

Added ten feature tests in `tests/Feature/BroadcastMessageAuthorizationTest.php` for platform broadcast authorization and validation, group-owner authorization, group broadcasts, direct-to-member messages, recipient-selection validation, and invalid group/recipient boundaries.

The administrator broadcast controller now validates that the message is a string of at most 60,000 characters. The group recipient-selection endpoint validates a distinct array of existing users and confirms that every selected recipient is an active member of the selected group.

Group direct-message delivery now locks the active membership rows and inserts the full recipient batch within one database transaction. Pending, blocked, and unrelated users are rejected before any message is delivered. This also prevents a failed insert from leaving a partially delivered batch.

The registered-user Playwright journey now confirms that a regular user cannot open the platform administrator broadcast form (HTTP 403).

Verified at implementation commit `e4048bb05fbc5ed211a24c7e32bc4baa4eaa652d`:

- PHPUnit: **515 passed, 1,730 assertions**.
- Playwright: **7 passed**.
- Frontend unit tests: **3 passed**; production asset build passed.
- MySQL 8.4 and PostgreSQL 17 installer compatibility passed.
- MySQL 8.4 and PostgreSQL 17 independent-process concurrency integration passed.
- SPDX compliance passed.

CI:
- [Application suite](https://github.com/yvsoucom/yvsou-cms/actions/runs/49534575773)
- [Installer compatibility](https://github.com/yvsoucom/yvsou-cms/actions/runs/49534575775)
- [Database concurrency](https://github.com/yvsoucom/yvsou-cms/actions/runs/49534575814)
- [SPDX compliance](https://github.com/yvsoucom/yvsou-cms/actions/runs/49534575735)

The broader audit remains in progress. Seeded browser interactions for administrator/group message creation and delivery remain future work; the current browser test checks the regular-user authorization boundary.

## Post, comment, revision and local-file workflow coverage — 15 December 2026

Added 23 feature tests in `tests/Feature/PostWorkflowAuthorizationTest.php` covering standard and local-editor post creation, write permission, sanitization, post-owner editing rights, revision history and restore, comments/replies, post/domain association checks, audit status, trash/restore/permanent deletion, copy/move destination rights, duplicate associations, configured language IDs, and local-file reference metadata.

This pass found and fixed several defects:

- The standard and local post creation pages validated `groupid` as request input although it was supplied as a route parameter. Both controllers now read the route parameter and enforce domain write permission.
- An unchanged post edit returned after opening a database transaction. The no-change comparison now occurs before the transaction begins.
- Title-only edits were rejected because they produced no content diff. Such revisions now store a content snapshot, and revision reconstruction understands snapshot records.
- Restoring an older revision could reuse an existing version number. Restore now appends after the latest current version.
- The restore endpoint now propagates failed restore results instead of unconditionally returning JSON success.
- Trash, restore, audit and permanent-delete operations now require the exact post/domain association; permanent deletion requires the mapping to be trashed.
- Copy/move rejects duplicate or same-group associations, checks destination write permission, and language changes validate against the configured language set.
- The local-file editor previously referenced a missing `localstore` action, a nonexistent `post.update.local` route, and model properties that were not present. Added nullable `domain_posts.local_file` metadata with an idempotent migration, routed local creation through the shared authorized store workflow, and repaired the editor to use the shared update route and actual model fields. Local file paths are stored as reference metadata only; the application does not gain access to a user's client-side filesystem.

Verified at code/test commit `fa1fc6a9f3d18dfc5fb323f61c131fcfe5298606`:

- PHPUnit: **538 passed, 1,833 assertions**.
- Playwright: **8 passed**.
- Frontend unit tests: **3 passed**; production asset build passed.
- MySQL 8.4 and PostgreSQL 17 installer compatibility passed.
- MySQL 8.4 and PostgreSQL 17 independent-process concurrency integration passed.
- SPDX compliance passed.

CI:
- [Application suite](https://github.com/yvsoucom/yvsou-cms/actions/runs/49538320108)
- [Installer compatibility](https://github.com/yvsoucom/yvsou-cms/actions/runs/49538320127)
- [Database concurrency](https://github.com/yvsoucom/yvsou-cms/actions/runs/49538320105)
- [SPDX compliance](https://github.com/yvsoucom/yvsou-cms/actions/runs/49538320112)

Remaining work: seeded authenticated Playwright journeys for post create/edit/comment/revision/copy/move/restore, comment moderation, and file-library interactions. The broader application-wide controller audit remains in progress.



## Authenticated post and comment browser journey — 15 December 2026

Added an isolated E2EBrowserSeeder fixture and a dedicated Playwright journey in tests/e2e/post-comment-workflow.spec.js. The CI browser job seeds a known test-only owner, domain and initial post after migrating its disposable SQLite database; the seeder refuses to run outside the testing environment. No production seed data or real user account is created.

The browser test signs in through the login form and uses the rendered interface to:
- Open a seeded post from the domain's post listing.
- Open the standard post creation page, fill in title and HTML content, submit the form, and verify the saved post content.
- Open the post action menu, enter the editor, change the title and content, submit, and verify the updated content.
- Open the comment form, submit a top-level comment, and verify that the saved comment appears on the post page.

The first browser run exposed a test-selector issue rather than an application defect: Laravel's route() helper rendered absolute form action URLs, while the new test initially matched only relative paths. The selectors now match the stable URL suffix and the complete browser suite passes.

Verified at commit 0cbfe3f26f714191a66a4a200146a5c565426325 on dev-4:
- PHPUnit: **538 passed, 1,833 assertions**.
- Playwright: **9 passed**, including the authenticated create/edit/comment journey.
- Frontend unit tests: **3 passed**; production asset build passed.
- Complete installer compatibility passed on **MySQL 8.4** and **PostgreSQL 17**.
- SPDX header compliance passed.
- Independent-process database concurrency workflow was still running at the time of this documentation update; its result is tracked separately and is not claimed here.

CI:
- [Application test suite](https://github.com/yvsoucom/yvsou-cms/actions/runs/49541308106)
- [Database installer compatibility](https://github.com/yvsoucom/yvsou-cms/actions/runs/49541308127)
- [SPDX compliance](https://github.com/yvsoucom/yvsou-cms/actions/runs/49541307997)

Remaining browser coverage: comment moderation/approval if supported by the current UI, revision history and restore, copy/move, file-library upload/download, and end-to-end booking once a booking UI exists. The current booking feature is exposed through authenticated HTTP endpoints, so it remains covered by feature tests rather than a fictitious browser page.


## Authenticated post, revision, copy/move, and file-library browser expansion — 15 December 2026

At commit 4005310d908dd5ff7d4dd4fb832f0e823305ffe7 on dev-4, the authenticated Playwright journeys now cover:

- Login as a seeded owner and create, edit, and comment on a post through rendered forms.
- Open the revision-history modal, retrieve the revision list, and restore an earlier saved revision.
- Copy the restored post into a second owner-managed domain using the copy form.
- Move a different post into that destination domain and verify it disappears from the source listing and appears in the destination listing.
- Upload an image using the editor's upload dialog, retrieve it through the file-library picker, insert it into the editor, save the post, and verify the protected image renders from storage in the resulting post.

The browser fixture seeder now creates two isolated owner-managed domains and a separate movable post. It still refuses to run unless APP_ENV=testing. Upload content is made unique per browser attempt so Playwright retries do not collide with the content-addressed attachment metadata constraint.

Comment moderation was specifically audited rather than assumed. The web routes expose comment submission and comment-rights settings, but no web action or page to approve/reject comments. The API comment update request currently accepts comment content and parent only; it does not expose the approval state. The comment_approved field and approved-only API listing therefore do not constitute a usable moderation workflow. No fake browser moderation journey was added. This remains a product feature gap until a real moderator interface and authorized state transition are implemented.

Verified at commit 4005310d908dd5ff7d4dd4fb832f0e823305ffe7:
- PHPUnit: **538 passed, 1,833 assertions**.
- Playwright: **10 passed**, including the authenticated post/revision/copy/move and file-library journeys.
- Frontend unit tests: **3 passed**; production asset build passed.
- Complete web installer compatibility passed on **MySQL 8.4** and **PostgreSQL 17**.
- Independent-process database concurrency checks passed on **MySQL 8.4** and **PostgreSQL 17**.
- SPDX header compliance passed.

CI:
- [Application test suite](https://github.com/yvsoucom/yvsou-cms/actions/runs/49545226097)
- [Database installer compatibility](https://github.com/yvsoucom/yvsou-cms/actions/runs/49545226124)
- [Database concurrency integration](https://github.com/yvsoucom/yvsou-cms/actions/runs/49545226156)
- [SPDX compliance](https://github.com/yvsoucom/yvsou-cms/actions/runs/49545226110)

Remaining browser/product gaps: implement an actual comment moderation interface before adding approve/reject browser tests; add local-file metadata editor interactions; add race-focused duplicate copy/move tests; and add a booking browser journey only if a browser-facing booking page is introduced.



## Latest CI verification — 15 December 2026

The current `dev-4` head `0e349ed8b36954116fc75548c40b76b16c64df06` passed the full CI matrix:

- PHPUnit: **538 passed, 1,833 assertions**.
- Playwright: **10 passed**, including authenticated post/revision/copy/move and file-library upload/insertion journeys.
- Frontend unit tests: **3 passed**; production asset build passed.
- MySQL 8.4 and PostgreSQL 17 installer compatibility passed.
- MySQL 8.4 and PostgreSQL 17 independent-process contention tests passed.
- SPDX header compliance passed.

Evidence: [application suite](https://github.com/yvsoucom/yvsou-cms/actions/runs/49545705527), [installer compatibility](https://github.com/yvsoucom/yvsou-cms/actions/runs/49545705526), [database concurrency](https://github.com/yvsoucom/yvsou-cms/actions/runs/49545705555), and [SPDX compliance](https://github.com/yvsoucom/yvsou-cms/actions/runs/49545705506).

The first CI attempts on intermediate commits were superseded by later commits while fixes were being pushed. The results above are from the final current head, not those cancelled or failed intermediate runs.

Outstanding items: comment moderation requires implementation of an actual authorized moderator workflow; local-file metadata editing and race-focused copy/move duplicate tests remain. Booking is still an API workflow rather than a browser-facing page.

## Domain trash and permanent subtree deletion — 16 December 2026

Permanent domain deletion is now implemented on `dev-4`. Trash and restore remain selected-domain-only operations. Permanent deletion validates the selected domain and every direct/indirect descendant inside a database transaction; if any node is active, missing, or part of a malformed cycle, no rows are deleted.

When eligible, deletion removes the subtree's domain records and domain-scoped relationships, including memberships, incoming/outgoing hierarchy links, grants in either direction, permission state, unread state, domain-targeted messages, message templates, download metadata, dictionary ownership, localized dictionary entries, and domain/post associations.

Post content is shared independently from its domain associations. A post association is removed only for the deleted subtree. The post, comments, and revision history are removed only when no domain association remains for that post. Shared posts remain intact.

Added `tests/Feature/DomainPermanentDeletionTest.php` to verify complete subtree cleanup, preservation of shared posts, and rejection of permanent deletion when any descendant remains active. Updated the existing domain deletion authorization test to assert the implemented successful deletion rather than the former HTTP 501 placeholder.

Verified at commit `5c0a1ff87851f0dea9315d45a3a4669ff2ac95be`:
- PHPUnit: **575 passed, 1,997 assertions**.
- Playwright: **15 passed**.
- Frontend unit tests: **3 passed**; production asset build passed.
- Complete web installer compatibility passed on **MySQL 8.4** and **PostgreSQL 17**.
- SPDX header compliance passed.

CI:
- [Application test suite](https://github.com/yvsoucom/yvsou-cms/actions/runs/49675303475)
- [Installer compatibility](https://github.com/yvsoucom/yvsou-cms/actions/runs/49675303504)
- [SPDX compliance](https://github.com/yvsoucom/yvsou-cms/actions/runs/49675303538)

The database concurrency workflow was automatically triggered by the branch update but is not part of this domain-deletion change; concurrency work remains deferred as previously agreed.

## Domain lifecycle follow-up — active-parent creation guard — 16 December 2026

The lifecycle audit found that the web subdomain-creation endpoint checked the caller's `ADDSUB` permission but did not verify that the selected parent path was active. This could create a new child under a trashed parent, leaving the new child inaccessible through normal active-path navigation.

Both `DomainViewController::storesub` and the lower-level `DomainService::insertDomainTree` now reject creation unless the parent is the special root target `0` or an active domain path. Existing child domains remain independently manageable; this change only prevents adding new children beneath an inactive parent.

The API domain-trash endpoint now checks the result of the selected-domain trash operation and returns HTTP 409 if the state transition did not occur, rather than reporting false success.

Regression coverage added for:
- Rejecting subdomain creation beneath a trashed parent without creating dictionary/domain rows.
- Allowing subdomain creation beneath an active parent when the owner has `ADDSUB`.
- Existing API test coverage that trashing a parent leaves its child untrashed.
- Rejecting permanent deletion when a hierarchy link points to a missing descendant record, without partially deleting the selected domain or its dictionary.

The broader table-reference review found additional global tables (message casts/reads, search indexes, and upload-attachment registry) that do not carry a domain key and therefore must not be indiscriminately deleted during a domain purge. Uploaded files and globally scoped attachment records remain intentionally retained until ownership can be proven. A separate unresolved item is the legacy convention that infers dictionary IDs from the final numeric segment of a domain ID; this needs further review against API-created domain IDs before changing cleanup behavior.

## Domain workspace UI and permission-aware controls — 16 December 2026

The Laravel domain overview now presents actions according to the current user's effective domain rights. Post creation requires `WRITEDIR`; child-domain creation requires `ADDSUB`; metadata editing, rights management, group-management actions, and visibility changes require domain-management authority. The child-domain form GET endpoint now enforces `ADDSUB` and rejects inactive parent paths, matching the existing store endpoint.

The domain forms display validation summaries, the rights editor labels each permission group for assistive technology, and keyboard focus indicators are visible in both light and dark themes.

Coverage added:
- Feature tests for directory writers without `ADDSUB`, users with `ADDSUB`, and the separation of read/write permissions from child creation.
- Domain overview rendering test confirming that a writer can create posts but does not receive domain-management links.
- Playwright coverage for the domain overview at a 390px viewport, writer-visible post actions, and owner-visible management controls.

Verified on `dev-4` at commit `7bedd1e0e4ddc62c69b25d649972e3930fc5def6`:
- PHPUnit: **658 passed, 2,308 assertions**.
- Playwright: **33 passed**.
- Frontend unit tests and production asset build: passed.
- PHP syntax and route registration: passed.
- SPDX header compliance: passed.
- Complete installer compatibility: MySQL 8.4 and PostgreSQL 17 passed.


## Shared Blade form components — 16 December 2026

Added reusable `x-form-field` and `x-form-error-summary` components. The field component associates labels with controls, displays required indicators and optional hints, and renders field-level validation messages. The summary component renders an accessible error summary only when messages exist.

The child-domain creation and domain metadata editing views now use these shared components while preserving their existing request field names, hidden domain IDs, route names, HTTP methods, language handling, and validation behavior. The components are presentation-only; controller authorization and validation remain authoritative.

Feature coverage verifies that both domain forms render the shared field wrapper and that an invalid child-domain submission returns to the form with an accessible validation summary.

## Shared Laravel UI components — 16 December 2026

Standardized the existing primary, secondary, and danger Blade button components without changing their public component names or default button types. Added shared `x-alert`, `x-responsive-table`, and `x-confirm-dialog` components, and added accessible dialog semantics to the existing modal component.

Applied the new components to the domain overview and rights editor:
- Flash messages use polite status announcements.
- Domain exit and public-visibility changes require explicit confirmation; the original routes, CSRF protection, PATCH method override, and hidden domain ID are preserved.
- The rights table is wrapped in a keyboard-focusable, labelled horizontal-scroll region.
- Rights-page success and validation feedback use the shared alert and error-summary components.

Regression coverage verifies alert severity semantics, confirmation form fields and dialog labels, responsive table rendering, and the browser confirmation/cancel flow. Frontend presentation does not replace server-side authorization.


## Post lifecycle confirmation and responsive table UI — 17 December 2026

The post detail view now uses the shared `x-responsive-table` wrapper for its information table and `x-confirm-dialog` for trash and permanent deletion. The native JavaScript confirmation prompts were removed.

The existing action semantics are preserved:
- Trash submits to the existing post trash route using PATCH.
- Permanent deletion submits to the existing destroy route using DELETE.
- CSRF protection and method spoofing remain provided by the shared confirmation component.
- The confirmation dialogs retain the existing localized prompt and action labels.

A feature test renders the post detail view in both active and trashed states, checking the accessible responsive-table region, unique dialog names, correct action URLs, DELETE method override, and absence of native `confirm()` handlers.


## Plugin administration shared UI adoption — 17 December 2026

The administrator plugin manager now uses the shared alert, error-summary, responsive-table, form-field, primary-button, and confirmation-dialog components.

The plugin delete dialog is rendered only for a plugin that is not the protected default theme, is disabled, and is not the currently active theme. The active-theme condition matches the controller's existing server-side prohibition. The upload field and submit action preserve the existing `plugin_zip` field, ZIP validation, multipart form, and route.

Feature coverage verifies the admin page's accessible success announcement, labelled responsive table, upload label/control, and the DELETE confirmation dialog for a disabled non-active plugin. Existing controller tests continue to verify that unauthorized users cannot access plugin management and that enabled, default, and active plugins cannot be deleted.


Verified at implementation commit `5ea0b05117d9095e39afe1ac8d2c2098ce177ea1` on `dev-4`:

- PHPUnit: **665 passed, 2,375 assertions**.
- Playwright: **33 passed**.
- Frontend unit tests: **3 passed**; production asset build passed.
- PHP syntax and route registration passed.
- SPDX header compliance passed.

The installer compatibility workflow was retried, but both database jobs were blocked during container initialization by Docker Hub HTTP 429 rate limiting while pulling the `php:8.4-cli` image. The installer test commands were skipped before application setup; this is an external image-registry availability issue, not an installer test failure. The concurrency workflow remains outside this UI phase, as previously deferred.

## Shared booking service refactor — 18 December 2026

The Web booking controller and API V1 booking controller now delegate booking request creation, provider upload/state transition, participant download authorization, active-domain checks, safe booking-file path validation, and booking payload construction to the shared `App\\Services\\BookingService`.

The existing `tests/Feature/BookingWorkflowTest.php` covers the Web booking endpoints, and `tests/Feature/Api/BookingApiIntegrationTest.php` already covers the API V1 booking contract (request scope, author self-request denial, participant listing, provider upload, participant download, and invalid file rejection). These suites must be rerun against the shared-service commits; an explicit API upload-persistence-failure cleanup regression remains a useful addition. GitHub Actions validation for the refactor was pending when this entry was first written.


## Transport-neutral post authorization service — 18 December 2026

Added `app/Services/PostAccessService.php` as a shared authorization service whose post-read, comment-write, and domain-write decisions receive an explicit `User|null` actor. The service checks active post/domain associations and complete active domain paths before applying author/admin overrides, and evaluates hidden-domain membership/grants and the existing numeric domain/file/comment rights.

The API Post, Comment, and Search controllers now call this service with the authenticated actor. The existing `ApiPostAccessService` remains as a backward-compatible adapter for other API call sites while migration continues. `BookingService` now depends directly on `PostAccessService` and passes the requester explicitly, removing its dependency on the API-named adapter and current request guard.

Added a regression test that calls the shared service with an explicit member while no authenticated guard actor is set, and verifies that the same private-domain post is denied to a null/guest actor. The test also exercises the domain `WRITEDIR` decision. Existing visibility integration tests continue to cover private-domain membership, direct and group grants, owner/author/admin visibility, and trashed-path denial.

This is an incremental extraction, not yet a complete authorization consolidation: legacy `RightsService` still contains request-global checks used by other application areas, and the compatibility adapter remains until all callers are migrated. Full PHPUnit, browser, and database-matrix validation for these commits is pending; no pass claim is made here.


## Authorization consolidation — 18 December 2026

Extended the transport-neutral `PostAccessService` to support exact post/domain authorization, comment permission checks, and domain capability checks. The exact-association methods require a live post/domain association and a complete active domain path before applying owner, author, membership, grant, public-right, or configured administrator rules. Comment permission is tied to the same post/domain association that the actor can read, preventing rights from one association being borrowed for another.

The legacy `RightsService` remains as a Web compatibility facade for redirect/response behavior and attachment ownership, but its core `checkFileAccess`, `checkCommentRightPermission`, and `checkRightPermission` decisions now delegate to `PostAccessService`. The Web `SearchService` and the `User` model's comment/domain-right helpers now call the shared service with an explicit actor.

Updated the API comment security tests to mock the service actually used by the migrated API controllers. Extended the explicit-actor visibility test to verify that a member with `WRITEDIR` can write within a domain but still cannot update domain metadata through `canUpdateDomainRights`.

The API-named `ApiPostAccessService` and its legacy compatibility assertion have been removed; all current production callers use `PostAccessService`. PHPUnit, browser, SPDX, and MySQL/PostgreSQL workflows for this batch have not yet been confirmed; no pass claim is made.


### Protected attachment authorization extraction — 18 December 2026

Added `AttachmentAccessService` to centralize registered attachment ownership lookup and protected-file authorization. It resolves ownership by the exact stored path (not basename), rejects unknown metadata records and unsafe paths, and permits sharing only through the exact active post/domain association. The uploader shortcut is evaluated only after any supplied post/domain context has passed the active-association and active-ancestor checks.

`ProtectedFileController` now calls the shared service with the actor explicitly. The Web Post controller uses it for attachment-owner lookup. The old `RightsService` methods remain as compatibility wrappers, while its duplicated attachment authorization implementation has been removed. Existing `ProtectedFileAccessSecurityTest` exercises the protected download route for unregistered files, exact-path collisions, unrelated domains, active sharing, trashed associations, and uploader access under trashed-domain conditions.

The application and SPDX workflows for the current batch are still pending; no test-pass claim is made.


## Shared domain membership service — 18 December 2026

Added `app/Services/DomainMembershipService.php` for the shared membership status, join, leave, pending-request approval, and manager-removal workflows. Web group routes and API V1 membership endpoints now delegate membership state changes to this service; controllers retain their existing redirect and JSON response contracts. The service receives explicit actors for user-driven operations, validates active domain paths, serializes mutations in database transactions, and never allows a blocked user to remove their own block.

The domain workspace now receives membership status from the same service rather than querying membership state independently in the Blade template. Existing Web group authorization tests and API membership security tests exercise these paths. On the first CI run after extraction, 687 PHPUnit tests passed and one controller unit test failed because its leave fixture omitted the active domain record now required by the shared service; the fixture has been corrected. The browser job passed. A fresh full workflow is required to validate the corrected fixture and membership refactor together.


### Domain membership service validation — 18 December 2026

The first membership-service run exposed one outdated controller unit-test fixture that attempted to leave a group without creating an active domain. The fixture was corrected to include the active `DomainManager` record; this preserves the service invariant that membership transitions apply only to active domains.

Validated on `dev-4` at commit `a57867e5c87cee2a67cbcd54437df3bc14f8801a`:

- PHP syntax and complete PHPUnit suite: **688 passed, 2,540 assertions**.
- Installer wizard: passed.
- Frontend unit tests and production build: passed.
- Playwright browser tests: passed.
- SPDX header compliance: passed.

The same shared membership service is used by Web group actions and API V1 membership endpoints. The Blade domain workspace now receives membership status from the controller, which queries the service with the explicit current user.


### Domain administration and grant service extraction — 18 December 2026

API domain grant listing, creation, and deletion now delegate to `DomainGrantService`; the owner/admin rule is centralized in `DomainAdministrationService` and shared with API membership administration. Existing API authorization-boundary coverage verifies that the owner can list grants and an outsider is forbidden. A fresh application and SPDX workflow is required for this change batch.


### Domain administration and grant service validation — 18 December 2026

Added API authorization coverage for owner-only grant creation/deletion and outsider denial, plus a regression test proving that the shared domain administration service respects the configured administrator override. The Web `group.manager` middleware now uses the same service and rejects inactive domain paths. The SPDX workflow passed for the middleware integration commit; the full application suite is running for the latest changes and must complete before this batch is considered validated.


Validation completed for shared domain administration and grants — 18 December 2026

The first run exposed a missing test import for the configured administrator-override regression test; the imports were corrected and the complete workflow rerun.

Validated on `dev-4` at commit `4baa49cdb8611a02198e51ffb08701e0a0a91532`:

- Installer wizard: passed (1 test, 28 assertions).
- PHP syntax and full PHPUnit suite: **689 passed, 2,550 assertions**.
- Frontend unit tests and production build: passed.
- Playwright browser tests: passed.
- SPDX Header Compliance Check: passed.

The API grant integration test verifies outsider denial, owner grant creation, and owner deletion. The domain administration regression test verifies that administrator bypass follows `ConstantService::$adminHasAllRights`.


### Domain access and read-side capability validation — 18 December 2026

Added a regression test covering the current-user permissions endpoint for a hidden domain: an administrator cannot view it when `adminHasAllRights` is disabled, and can view it and receives the matching management capabilities when enabled. The domain detail/list and membership-list endpoints now use the shared domain access and membership services.

Validation completed on code commit `6956873f24874b82ac2ff1e226b1fb3b8f5b95d8`:

- Installer wizard: passed (1 test, 28 assertions).
- PHP syntax and route-registration checks: passed.
- Full PHPUnit suite: **690 passed, 2,556 assertions**.
- Frontend unit tests and production build: passed.
- Playwright browser tests: passed.
- SPDX Header Compliance Check: passed.

The initial run identified an administrator trash-list visibility regression. The listing behavior was restored without weakening owner/admin checks on mutations, and the complete workflow passed on the corrected code commit.

### Backend concurrency audit — 18 December 2026

A static backend concurrency review was recorded in [backend-concurrency-audit.md](architecture/backend-concurrency-audit.md), based on `dev-4` commit `3099245009398a57ecd623d737d407d9bcedd735`.

The review identified seven findings covering domain-tree creation versus deletion, concurrent post revisions, post association deletion, domain grant uniqueness, duplicate booking requests, booking upload versus post/domain lifecycle changes, and membership authorization rechecks under lock.

This is an audit report, not a concurrency-test pass. No runtime behavior was changed in this audit commit. The findings require independent-connection integration tests against MySQL and PostgreSQL; SQLite-only tests are insufficient to validate row-lock behavior. Remediation is prioritized in the audit document.


### Backend concurrency remediation — C-01 and C-02 — 18 December 2026

Implemented the first two high-priority concurrency fixes on `dev-4`:

- C-01: Web and API child-domain creation lock registered ancestors root-to-leaf and revalidate the active parent path inside the transaction. Functional tests cover active and trashed ancestor paths.
- C-02: Web post edits/restores lock the post row before revision allocation. The editor sends its original `updated_at` value and stale submissions receive HTTP 409. A migration preflights duplicate revision numbers and adds a unique `(postid, version)` constraint without modifying legacy data.
- Added tests for stale edit rejection and database rejection of duplicate revision numbers.

These changes are not yet considered fully validated. The application and SPDX workflows for the latest code are still running. SQLite functional tests do not prove row-lock serialization; independent-connection concurrency tests on MySQL and PostgreSQL remain outstanding. API optimistic concurrency also remains to be assessed.


### Backend concurrency remediation — C-03 — 18 December 2026

Serialized post association changes and permanent deletion on the parent `domain_posts` row:

- Copy/move, trash/untrash, permanent deletion, and language reassignment now lock the post first, then the association row.
- Permanent deletion rechecks the requested association's trashed state and the complete active-association set inside the transaction before deleting the post, associations, and revisions.
- Added a feature regression test covering a post shared across two domain associations, including trash/untrash and final deletion.
- The implementation is covered by the application workflow, which is running for the current `dev-4` head. Independent-connection race tests on MySQL and PostgreSQL remain required; SQLite functional tests do not prove row-lock behavior.

The lifecycle regression uses the registered PATCH routes for trash/untrash and DELETE for permanent removal; the test was corrected before final CI validation.


### Backend concurrency remediation — C-04 — 18 December 2026

- Domain grant creation and deletion now serialize on the active parent domain row. Deletion rechecks the active path and owner/admin authority after acquiring the lock, then locks the target grant row.
- Added unique database constraints for user grants `(domainid, userid)` and group grants using a SHA-256 digest of the `(domainid, grant_domain)` pair. This compact key avoids MySQL utf8mb4 composite-index length limits for two 600-character columns while preserving per-domain uniqueness.
- The migration checks for legacy duplicates first and aborts with the conflicting key; it does not discard or merge grants automatically.
- Model regression tests cover duplicate rejection and digest maintenance.
- SPDX and application workflows are being checked for the current branch head. Independent-connection MySQL/PostgreSQL race tests remain outstanding.


## Booking and membership concurrency validation — 19 December 2026

The latest \`dev-4\` implementation closes two remaining concurrency gaps from the backend audit:

- Provider uploads now recheck the post, provider, active domain association, and pending booking state under the shared domain → post → association → booking lock order.
- Permanent deletion of an orphaned post removes its private booking file only after the database transaction commits.
- The independent-process harness races booking upload against domain-subtree trash and permanent deletion on both MySQL and PostgreSQL.
- Membership approval/removal now recheck owner/admin authority after locking the active domain path; Web and API callers share this service decision.
- API booking creation is rate-limited; the file-library modal stacking issue that caused one flaky Playwright retry is corrected.

Verified at code commit \`8abf5a8216115038ef6d323d71edeaba2fd90758\` on \`dev-4\`:

- PHPUnit: **718 passed, 2,692 assertions**.
- Installer wizard: passed.
- Frontend unit tests: **3 passed**; production build passed.
- Playwright: **33 passed**, no flaky retries.
- Independent-process concurrency: MySQL 8.4 and PostgreSQL 17 both passed, including booking upload versus permanent domain-subtree deletion.
- SPDX header compliance passed.

Workflow evidence:
- [Application test suite run 50388849668](https://github.com/yvsoucom/yvsou-cms/actions/runs/50388849668)
- [Database concurrency integration run 50388849602](https://github.com/yvsoucom/yvsou-cms/actions/runs/50388849602)
- [SPDX compliance run 50388849679](https://github.com/yvsoucom/yvsou-cms/actions/runs/50388849679)

The duplicate-booking policy in C-05 remains intentionally undecided; no uniqueness rule has been imposed.
