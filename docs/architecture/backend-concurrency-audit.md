<!--
SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-FileContributor: Lican Huang
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
-->

# Backend Concurrency Audit

**Audit branch:** `dev-4`  
**Audited commit:** `f659597d537a4fd1da129f5bd5e32007da9346b0`  
**Scope:** Laravel backend transaction boundaries, row locking, database invariants, and filesystem/database coordination.

This is a static code audit. The findings below are not claims that concurrent production requests have already reproduced the failures. Database-engine behavior and interleavings still need dedicated integration tests.

## Executive summary

The backend already has several good concurrency controls:

- Domain membership transitions lock the active domain row and then the membership row inside a transaction. The `domain_names(domainid, userid)` unique constraint is an additional invariant.
- Booking provider uploads store the file first, then lock the booking row before changing `pending` to `relay`; a losing concurrent upload removes its newly stored file.
- Domain creation and title updates use transactions, and `domain_title_registry` has a unique `(lang, normalized_title)` constraint.
- Post/domain associations have a unique `(postid, groupid)` constraint, and copy/move operations use transactions and source-row locks.

The initial audit identified several read-check-write gaps. Follow-up implementation now addresses the original C-01 through C-13 findings on `dev-4`; each finding below records its implementation and the level of validation actually completed.

## Findings

### C-01 — Child-domain creation can race with parent trash or permanent deletion

**Severity:** High  
**Status:** Implemented and validated by independent-process MySQL and PostgreSQL race tests on commit `ea0b641eb5dd5e467955887bcf3d97b759acc312`.

**Original finding:** Child creation could validate an active parent before its transaction, then insert the child and hierarchy link without locking/revalidating the parent. Parent trash or subtree deletion could therefore race with creation.

**Correction:** Both `DomainService::insertDomainTree()` and `insertApiDomain()` now call `lockActiveParentPathForChildCreation()` inside their creation transaction. It locks registered parent rows root-to-leaf, rejects trashed/missing requested parents, and revalidates the explicit hierarchy path before inserting the child. Domain trash locks the selected `domain_managers` row, while permanent subtree deletion locks the same hierarchy root-to-leaf. These operations therefore serialize on the parent row relevant to child creation. Root creation (`parentDomainId === '0'`) remains a separate path.

**Regression test:** The database concurrency harness now races an independent child-creation worker against a parent-trash/permanent-delete worker. It accepts only two legal outcomes: child creation wins and deletion refuses the active descendant (HTTP-style status 409), or deletion wins and child creation rejects the now-missing/inactive parent (404). The test runs in the MySQL and PostgreSQL concurrency workflows.

### C-02 — Post revision numbers can collide and concurrent edits can overwrite one another

**Severity:** High  
**Status:** Implemented on `dev-4`; API edit contention is covered by the MySQL/PostgreSQL independent-process workflow.

**Correction:** Web edit and revision restore lock and reload the parent post before calculating the next revision number or reading current content. Migration `2026_12_18_000001_add_unique_post_revision_version.php` adds a unique `(postid, version)` constraint after preflighting legacy duplicates; it refuses to silently rewrite duplicate history. API updates also lock the post and optionally compare `expected_updated_at`, returning HTTP 409 when a client submits a stale timestamp.

**Regression coverage:** The database concurrency harness races two API edits using the same `expected_updated_at` and requires exactly one success and one HTTP 409. Feature tests cover revision history and restore behavior.

### C-03 — Permanent post deletion can race with association copy/move

**Severity:** High  
**Status:** Implemented on `dev-4`; independent-process MySQL/PostgreSQL tests cover competing association mutations and deletion/edit contention.

**Original finding:** The Web destroy flow checked trash/active-association state before its deletion transaction, while copy/move locked only the association row. This allowed a concurrent association mutation to race with permanent deletion.

**Implemented:** The parent `domain_posts` row is now the shared serialization point. Association copy/move lock the post before locking or changing association rows. Web trash, untrash, permanent deletion, and language reassignment also lock the post first, then lock and re-read the relevant association. Permanent deletion now checks the trashed state and active-association set after acquiring the parent lock, then deletes the post, associations, and revisions in one transaction. All these paths use the same post-before-association lock order.

**Regression coverage:** Feature tests verify multi-association lifecycle behavior. The independent-process harness also races competing copy/move operations and permanent domain deletion against post editing on MySQL and PostgreSQL.

### C-04 — Domain grants can be duplicated and deletion does not share the create lock

**Severity:** Medium  
**Status:** Implemented on `dev-4`; concurrent grant creation is exercised on MySQL and PostgreSQL.

**Original finding:** Grant creation serialized on the parent domain row, but deletion did not use that lock. Neither grant table enforced uniqueness for its logical key.

**Implemented:** Grant deletion now runs in a transaction, locks and revalidates the active parent domain, rechecks management authority, then locks and deletes the requested grant. Creation and deletion therefore share the parent-domain serialization point. A new migration preflights existing duplicates without silently deleting data and adds unique constraints for user grants `(domainid, userid)` and group grants `(domainid, grant_domain)`.

The group target column can be 600 characters; indexing both 600-character strings directly is not portable to MySQL's utf8mb4 index-byte limit. The migration therefore adds a SHA-256 digest column, backfills existing rows, and enforces uniqueness on a SHA-256 digest of the `(domainid, grant_domain)` pair. `DomainGrantGroup` maintains the digest on model saves. The original `grant_domain` remains unchanged for reads and authorization checks.

**Regression tests:** Model tests verify duplicate user/group grants are rejected by the database and verify the group digest is maintained. The migration aborts with an actionable message if legacy duplicates exist, requiring explicit data review before deployment. Functional tests do not replace two-connection MySQL/PostgreSQL concurrency tests.

### C-05 — Booking request reapplication policy and stale-post checks

**Severity:** Medium  
**Status:** Product policy confirmed; transactional eligibility guard implemented on `dev-4`

**Product policy:**
- A requester may have only one active request for a given post. A second submission while the previous request is `pending` or `relay` is rejected with HTTP 409.
- Cancellation permits immediate reapplication. The new submission creates a new booking ID and retains the same `requester_id` and `post_id`.
- Rejection imposes a seven-day cooldown measured from the rejected booking's `updated_at` timestamp. Reapplication is allowed at or after that timestamp plus seven days.
- Historical booking rows are retained. There is deliberately no permanent unique constraint on `(post_id, requester_id)`, because cancellation and elapsed rejection cooldown permit legitimate later rows. The existing non-unique lookup indexes remain.

**Concurrency correction:** `BookingService::createRequest()` locks and reloads the post row, rechecks publication status, active domain association, read permission, and self-request restriction, then checks the requester's latest booking history before inserting. The post lock serializes submissions for the same post, preventing concurrent duplicate active requests through the shared service. Unknown prior statuses fail closed rather than being assumed eligible.

**Regression tests:** Feature coverage verifies duplicate pending requests are blocked, cancellation permits immediate reapplication, rejection blocks reapplication before seven days, reapplication is allowed at seven days, and stale route-bound post state cannot create a booking. Independent-connection MySQL/PostgreSQL race coverage remains important to verify the shared post-lock invariant.

**Status-transition endpoints:** The requester may cancel only their own `pending` booking; the current post owner may reject only a `pending` booking. Web and API endpoints both call `BookingService::cancelRequest()` / `rejectRequest()`. Both transitions lock post then booking, matching the post-to-booking suffix of the provider-upload lock order. The `relay` state is treated as fulfilled and cannot be cancelled or rejected through these actions. Web and API feature tests cover authorization, status guards, and cancellation/rejection behavior.

### C-06 — Booking upload preconditions are checked before the booking lock

**Severity:** Medium  
**Status:** Implemented and verified by independent-process MySQL/PostgreSQL upload-versus-subtree-deletion races.

**Correction:** The upload is staged outside the transaction, then the service locks active domain paths root-to-leaf, the post, the active association rows, and finally the booking. It rechecks provider identity, post publication state, active association, and pending booking state before committing. A failed transaction removes the staged file; post deletion removes safe private booking paths after commit.

**Regression test:** The independent-process harness races provider upload against root/child trash and permanent subtree deletion. MySQL and PostgreSQL runs verify that the deleted subtree, orphaned post, booking, and private file are all removed.

### C-07 — Membership authorization can become stale before approve/remove

**Severity:** Medium  
**Status:** Implemented and functionally verified on `dev-4`; authorization is rechecked inside the shared membership service transaction.

**Correction:** Approval and removal receive the actor explicitly, lock the active domain path root-to-leaf, and recheck `DomainAdministrationService::canManage()` inside the transaction before locking or changing membership rows. Web and API callers share this service-level authorization contract.

**Regression coverage:** Feature tests verify that a former owner cannot approve or remove members after ownership changes and that denied requests leave membership state unchanged. The database concurrency harness separately verifies parallel membership joins create only one membership row.

## Database-engine considerations

- `lockForUpdate()` is meaningful on MySQL and PostgreSQL transactional tables. SQLite does not provide equivalent row-level locking semantics; SQLite tests are useful for functional behavior but cannot establish production row-lock correctness.
- Run concurrency integration tests against both supported production engines (MySQL and PostgreSQL). Use independent database connections/processes; a single test connection or nested transaction does not reproduce competing transactions.
- Keep unique constraints as the final integrity boundary even when application code uses locks.
- Use a consistent lock order (domain before membership/grant; post before association/revision; booking before any subordinate state where applicable) to reduce deadlocks.
- Retry only known transient deadlocks/serialization failures, with bounded retries and idempotent transaction bodies. Do not blindly retry filesystem side effects.

## Existing protections worth preserving

- `domain_names(domainid, userid)` unique constraint.
- `domain_post_ids(postid, groupid)` unique constraint.
- `domain_title_registry(lang, normalized_title)` unique constraint.
- Domain membership operations lock the domain row and membership rows in transactions.
- Booking upload locks the booking row for the pending-to-relay transition and removes the staged file if the transaction fails.
- Domain permanent deletion locks collected domain rows and performs database cleanup transactionally.

## Remediation status

The original C-01 through C-12 findings have implementation on `dev-4`. Validation is not identical for every item:

1. C-01 — parent/child domain creation and deletion: independent-process MySQL and PostgreSQL race tests passed.
2. C-02 — revision numbering and stale API writes: unique database constraint, Web post-row lock, optional API optimistic token, and concurrent API edit tests implemented.
3. C-03 — post deletion and association mutations: shared post/domain locks and independent-process association/content contention tests implemented.
4. C-04 — grant uniqueness and mutation serialization: unique constraints, shared parent-domain lock, and concurrent grant-creation test implemented.
5. C-05 — booking reapplication policy: confirmed and implemented with transactional eligibility checks.
6. C-06 — booking upload versus post/domain lifecycle: independent-process MySQL and PostgreSQL race tests passed.
7. C-07 — membership authorization recheck: shared service authorization under the root-to-leaf domain-path lock and regression tests implemented.
8. C-08 — post audit-status transitions: shared post lock and MySQL/PostgreSQL race tests passed.
9. C-09 — comment moderation after trash: lifecycle guard and regression test passed.
10. C-10 — post edit/revision restore after trash: Web/API lifecycle guards and regression tests passed.
11. C-11 — group-grant target deletion: deterministic source/target path locks and MySQL/PostgreSQL race tests passed.
12. C-12 — API domain-settings update versus deletion: domain-path lock and MySQL/PostgreSQL race tests passed.
13. C-13 — membership join versus ancestor trash: root-to-leaf lock for join/leave and a coordinated parent-lock race test added; CI pending.

The complete application suite, frontend/browser tests, and SPDX checks passed for C-12. C-13's coordinated membership race is awaiting CI. Further work should focus on expanding race coverage for grant deletion and membership authorization changes, reviewing any remaining direct database writers, and preserving the lock-order invariant.


## Follow-up implementation and validation — 19 December 2026

### C-06 — Booking upload versus post/domain lifecycle

**Status:** Implemented and verified on \`dev-4\`; independent-process MySQL/PostgreSQL race test passed.

Provider upload stages the file, then locks active domain paths root-to-leaf, the post, association rows, and finally the booking. It rechecks provider identity, post publication state, active association, and pending booking state before committing the transition. Any failed transaction removes the staged file.

Permanent deletion of an orphaned post captures only safe paths inside the corresponding private booking directory and deletes them after the outermost database transaction commits. Shared posts retain their booking rows and files while another association remains.

The independent-process harness races upload against root/child trash and permanent subtree deletion. It verifies that the domain rows, post, booking, and staged private file are all absent after deletion.

### C-07 — Membership authorization recheck under lock

**Status:** Implemented and functionally verified on \`dev-4\`; API regression tests passed.

Membership approval/removal receive an explicit actor, lock the active domain path root-to-leaf, and recheck \`DomainAdministrationService::canManage()\` inside the transaction. Web and API approval now share this service contract. API removal maps the service's forbidden outcome to HTTP 403.

Regression tests verify that a former owner cannot approve or remove members after ownership changes and that denied requests leave membership state unchanged.

### Database lock order

Provider upload uses the following lock order to match domain deletion:

1. Active domain path, root-to-leaf.
2. Post row.
3. Active post/domain association rows.
4. Booking row.

Filesystem writes remain outside the transaction. Failed uploads remove their staged file; successful uploads racing with permanent deletion are cleaned up by the post-deletion after-commit callback.

### Verification

At \`dev-4\` code commit \`8abf5a8216115038ef6d323d71edeaba2fd90758\`:

- 718 PHPUnit tests passed (2,692 assertions).
- 33 Playwright browser tests passed.
- MySQL 8.4 and PostgreSQL 17 independent-process concurrency workflows passed.
- SPDX header compliance passed.

C-05 product policy is now confirmed and implemented: one active request per requester/post pair; cancellation permits immediate reapplication; rejection imposes a seven-day cooldown. Historical booking rows are retained, and no permanent unique constraint is used.


### C-08 — Post audit-status actions bypass the shared post lock

**Severity:** Medium  
**Status:** Implemented and validated on `dev-4`; independent-process MySQL/PostgreSQL race checks, the full application suite, frontend/browser tests, and SPDX compliance passed on commit `e310bb6a147352b5fc2884adb8a49401f3e65421`.

**Finding:** The Web `auditcheck` and `audituncheck` actions previously authorized against a route-loaded post, checked the association, then updated `domain_posts.post_status` directly. They did not lock and reload the post row. These writes could race with ordinary edits, trash, association changes, or deletion, all of which use the post row as their serialization point. In particular, an audit action could overwrite a concurrent trash state.

**Correction:** Added `PostModerationService::setAuditStatus()`. It starts a transaction, locks the post through `PostMutationService`, rechecks management authority, rejects trashed posts with HTTP 409, locks the exact active post/domain association, and then changes the audit status. Both Web actions now call this service. The lock order is post then association, matching other post lifecycle mutations.

**Regression coverage:** Existing tests continue to verify successful audit/review transitions and reject unrelated domain IDs. A new feature test verifies that neither audit action can change a post already in trash. The independent-process concurrency harness now races a Web moderation-service operation against API trash and asserts that the final post state is trashed.



### C-09 — Comment moderation can race with API post trash

**Severity:** Medium  
**Status:** Corrected and validated on `dev-4`; regression test and full CI passed on commit `e310bb6a147352b5fc2884adb8a49401f3e65421`.

**Finding:** The shared `PostCommentService::moderate()` locked and reloaded the post, then checked for an active post/domain association and management authority. The API post-trash endpoint marks `domain_posts.post_status = 2` but does not trash the association row. Consequently, an owner could still approve or reject a pending comment after the post had entered the trash state. The Web trash flow usually also trashes its association, so the gap was specific to the API lifecycle representation.

**Correction:** After acquiring the shared post lock and rechecking management authority, comment moderation now rejects `post_status = 2` with HTTP 409. This preserves the post-first, comment-second lock order and avoids relying on association state as a proxy for post lifecycle state.

**Regression coverage:** A feature test marks a post as trashed while deliberately leaving its association active, then verifies that the moderation service rejects the transition. The existing test continues to cover trashed domain and association paths.


### C-13 — Child membership join can race with ancestor trash

**Severity:** Medium  
**Status:** Locking correction and a coordinated independent-process MySQL/PostgreSQL regression test added; CI pending.

**Finding:** `DomainMembershipService::join()` and `leave()` locked only the leaf `domain_managers` row, then checked the full path without locking ancestors. A concurrent trash of an ancestor could therefore commit after the path check but before a child membership insert, allowing a new membership under an inactive path.

**Correction:** Join and leave now acquire the complete active domain path root-to-leaf through `DomainService::lockActiveDomainPathForMutation()` before reloading the leaf and changing membership state. This matches approval/removal, child creation, group-grant mutation, domain trash, and permanent deletion lock ordering.

**Regression coverage:** The database concurrency harness holds the parent row lock in one process, starts a child membership join in another process, then commits parent trash. The join must wait for the parent lock and return 404; no membership may be inserted beneath the trashed parent. The coordinated race runs on MySQL and PostgreSQL.


### C-12 — API domain-settings updates can race with domain trash/deletion

**Severity:** Medium  
**Status:** Implemented and validated on `dev-4`; API domain-settings/deletion race passed on MySQL and PostgreSQL, and the full PHPUnit, frontend/browser, and SPDX workflows passed on commit `a3b25677abbb3eceb2b268c5eb8dd97229d45ba3`.

**Finding:** The API `DomainController::update()` previously loaded and authorized an active domain before directly updating its rights/visibility fields. It did not hold the domain-path lock during the write. A concurrent trash or permanent subtree deletion could therefore race with a stale settings update.

**Correction:** API settings updates now run in a transaction, lock the complete domain path root-to-leaf through `DomainService::lockActiveDomainPathForMutation()`, then reload the target domain and recheck current activity and management authority before saving. The lock order matches child creation, group-grant mutation, domain trash, and permanent deletion.

**Regression coverage:** The independent-process harness races an authenticated API `PATCH /api/v1/domains/{id}` against domain trash/permanent deletion. It accepts only a successful update followed by deletion, or a 404 after deletion wins, and verifies that no domain row remains. The test runs on MySQL and PostgreSQL.


### C-11 — Group-grant creation can race with target-domain deletion

**Severity:** Medium  
**Status:** Implemented and validated on `dev-4`; independent-process MySQL/PostgreSQL race tests, full PHPUnit, frontend/browser, and SPDX checks passed (database tests on `925890cb`; application checks on `e7baf217`).

**Finding:** `DomainGrantService::create()` serialized grant creation on the source domain, but a group grant also references a separate target domain through `grant_domain`. The target was checked for activity without locking its domain path. Permanent deletion of that target could therefore clean up existing grants and delete the target while a concurrent grant insert was still in flight, leaving a dangling reference.

**Correction:** Group-grant creation now locks both the source and target domain paths root-to-leaf in one deterministic lexicographic order before rechecking source-domain management authority and inserting the grant. This prevents target deletion from passing the grant insert and avoids opposite-direction grant requests acquiring the two paths in reverse order. User grants continue to lock only their source path.

**Regression coverage:** The concurrency harness runs opposite-direction group-grant creation simultaneously, then races grant creation against permanent deletion of the target. It verifies the target is deleted and no group-grant row remains with the deleted domain as either source or target. The test runs on MySQL and PostgreSQL.



### C-10 — Post content mutations remained possible after trash

**Severity:** Medium  
**Status:** Corrected and validated on `dev-4`; Web/API regression tests and full CI passed on commit `e310bb6a147352b5fc2884adb8a49401f3e65421`.

**Finding:** The Web editor, revision restore flow, and API update endpoint all serialized on the post row, but did not recheck the post lifecycle state after acquiring that lock. A stale editor request or a caller using the API could therefore modify a post after another request had moved it to trash. Revision restore had the same gap.

**Correction:** Web post update and revision restore now reject `post_status = 2` after locking and reloading the post. API post update returns HTTP 409 for a trashed post after its row lock and authorization check. No content, revision, or metadata write is performed in that case.

**Regression coverage:** Added Web tests for edit and revision-restore rejection, plus an API test that trashes a post and verifies a subsequent update returns 409 while preserving the original title and trash status.

**Locking invariant:** The lifecycle check occurs only after the shared post row lock is held. This prevents a check-then-write race with API/Web trash transitions.
