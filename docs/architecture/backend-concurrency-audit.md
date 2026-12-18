<!--
SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-FileContributor: Lican Huang
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
-->

# Backend Concurrency Audit

**Audit branch:** `dev-4`  
**Audited commit:** `cbe5c8edf9e66dcb6f7a82d105afdde846c81fdb`  
**Scope:** Laravel backend transaction boundaries, row locking, database invariants, and filesystem/database coordination.

This is a static code audit. The findings below are not claims that concurrent production requests have already reproduced the failures. Database-engine behavior and interleavings still need dedicated integration tests.

## Executive summary

The backend already has several good concurrency controls:

- Domain membership transitions lock the active domain row and then the membership row inside a transaction. The `domain_names(domainid, userid)` unique constraint is an additional invariant.
- Booking provider uploads store the file first, then lock the booking row before changing `pending` to `relay`; a losing concurrent upload removes its newly stored file.
- Domain creation and title updates use transactions, and `domain_title_registry` has a unique `(lang, normalized_title)` constraint.
- Post/domain associations have a unique `(postid, groupid)` constraint, and copy/move operations use transactions and source-row locks.

These controls do not yet cover all writers or all read-check-write sequences.

## Findings

### C-01 — Child-domain creation can race with parent trash or permanent deletion

**Severity:** High  
**Status:** Confirmed by code inspection

Both `DomainService::insertDomainTree()` and `insertApiDomain()` validate the parent path before entering their creation transaction. The transaction then inserts the dictionary, manager row, and parent-child link without locking and revalidating the parent manager row.

Permanent subtree deletion, by contrast, locks the domain rows it collects and removes the parent-child links. A child-creation request can therefore validate an active parent, pause, and then insert a child while another transaction trashes or permanently deletes that parent. Depending on timing, the result can be a child below a trashed parent or an orphaned child whose parent subtree has already been deleted.

**Recommended correction:** Inside the creation transaction, lock the parent `domain_managers` row with `lockForUpdate()`, verify it is still active, and only then create the child and link. Keep root creation (`parentDomainId === '0'`) as a separate path. Permanent deletion should use the same parent/child locking order where practical.

**Regression test:** Coordinate two independent database connections: pause child creation after beginning its transaction, permanently delete or trash the parent on another connection, then verify exactly one legal outcome (creation commits before deletion and is included in the deleted subtree, or deletion wins and creation is rejected). Run against MySQL and PostgreSQL, not SQLite alone.

### C-02 — Post revision numbers can collide and concurrent edits can overwrite one another

**Severity:** High  
**Status:** Confirmed by code inspection

The Web post update and restore workflows read `MAX(post_reversions.version)`, calculate the next integer, insert a revision, and update the post in a transaction, but do not lock the parent `domain_posts` row. The migration defines an index on `postid`, but no unique constraint on `(postid, version)`.

Two concurrent edits can read the same maximum version and both insert the same next version. They can also both start from the same old post content; the later post update overwrites the earlier edit even though both revision records may commit.

**Recommended correction:** Lock the parent post row at the start of every revision-producing transaction, reload current content after acquiring the lock, and calculate the next version only then. Add a unique `(postid, version)` database constraint after checking existing data for duplicates. Consider an explicit optimistic concurrency token for API updates so stale clients receive HTTP 409 rather than silently overwriting newer content.

**Regression test:** Use two independent connections to update the same post concurrently. Assert unique, monotonic versions and deterministic stale-write behavior.

### C-03 — Permanent post deletion can race with association copy/move

**Severity:** High  
**Status:** Implemented on `dev-4`; independent-connection MySQL/PostgreSQL race tests remain outstanding

**Original finding:** The Web destroy flow checked trash/active-association state before its deletion transaction, while copy/move locked only the association row. This allowed a concurrent association mutation to race with permanent deletion.

**Implemented:** The parent `domain_posts` row is now the shared serialization point. Association copy/move lock the post before locking or changing association rows. Web trash, untrash, permanent deletion, and language reassignment also lock the post first, then lock and re-read the relevant association. Permanent deletion now checks the trashed state and active-association set after acquiring the parent lock, then deletes the post, associations, and revisions in one transaction. All these paths use the same post-before-association lock order.

**Regression test:** A feature test exercises a post with multiple domain associations through trash, untrash, and final permanent deletion, verifying that the post remains while an active association exists and is removed only after all associations are trashed. This is functional coverage, not a substitute for a two-connection race test against MySQL and PostgreSQL.

### C-04 — Domain grants can be duplicated and deletion does not share the create lock

**Severity:** Medium  
**Status:** Implemented on `dev-4`; independent-connection MySQL/PostgreSQL race tests remain outstanding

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
**Status:** Confirmed TOCTOU window; practical impact depends on concurrent post/domain lifecycle operations

`BookingService::uploadForProvider()` validates that the post is active and published and that the caller is its author before storing the file and opening the transaction that locks the booking. It rechecks only the booking status after acquiring the booking lock. A post/domain lifecycle change can occur between the precondition check and the booking state transition.

The booking-row lock correctly prevents two provider uploads from both fulfilling the same pending booking, and the losing upload is cleaned up. It does not serialize the upload against post/domain trash or deletion.

**Recommended correction:** Define a consistent lock order for booking, post, and relevant association/domain rows. Recheck provider identity, post publication state, and active association inside the transaction before committing the booking transition. Keep filesystem storage outside the transaction with compensating cleanup, or use a staged upload state/outbox-style workflow if stronger crash recovery is required.

**Regression test:** Race upload with post trash and final domain-association deletion; assert no fulfilled booking points to an inactive/deleted post and no orphaned stored file remains.

### C-07 — Membership authorization can become stale before approve/remove

**Severity:** Medium  
**Status:** Confirmed TOCTOU window in API flow

The API membership controller checks owner/admin authority before calling `approvePending()` or `remove()`. The service then opens a transaction and locks the domain row, but it does not receive the actor and does not recheck authority after acquiring the lock. A concurrent ownership change or administrator-policy change can make the earlier authorization stale.

The state transitions themselves are better protected: join, leave, approve, and remove lock the domain row before changing membership rows, and the membership table has a unique composite constraint.

**Recommended correction:** Pass the actor into approve/remove and perform active-domain lookup, row lock, and `DomainAdministrationService::canManage()` inside the same transaction. Apply the same service-level authorization contract to Web callers.

**Regression test:** Race an ownership change against approve/remove and verify the mutation is authorized against the locked, current domain state.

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

## Recommended remediation order

1. C-01 domain-tree create/delete serialization — code implemented; DB-engine race tests outstanding.
2. C-02 post revision serialization and unique version constraint — Web path implemented; API optimistic concurrency and DB-engine race tests outstanding.
3. C-03 post deletion/association mutation serialization — code implemented; DB-engine race tests outstanding.
4. C-04 grant uniqueness and shared mutation lock.
5. C-07 membership authorization recheck under lock.
6. C-06 booking upload/lifecycle coordination.
7. C-05 booking duplicate policy decision and implementation.

The initial audit was static. C-01 and the Web portion of C-02 have since been implemented on `dev-4` with functional regression coverage. The remaining work includes C-02 API concurrency semantics and independent-connection race tests on MySQL and PostgreSQL, followed by remediation of C-03 through C-07.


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
**Status:** Implemented on `dev-4`; independent-process MySQL and PostgreSQL race checks passed on commit `4b4095e2c38e7dfa62e59e799ed28e5b7255ab9c`. The PHP namespace syntax issue found by the application workflow was corrected in the subsequent commit `0173f4e431a64da82f42aa636c6d165c7c4862f6`; the full application workflow is being rerun.

**Finding:** The Web `auditcheck` and `audituncheck` actions previously authorized against a route-loaded post, checked the association, then updated `domain_posts.post_status` directly. They did not lock and reload the post row. These writes could race with ordinary edits, trash, association changes, or deletion, all of which use the post row as their serialization point. In particular, an audit action could overwrite a concurrent trash state.

**Correction:** Added `PostModerationService::setAuditStatus()`. It starts a transaction, locks the post through `PostMutationService`, rechecks management authority, rejects trashed posts with HTTP 409, locks the exact active post/domain association, and then changes the audit status. Both Web actions now call this service. The lock order is post then association, matching other post lifecycle mutations.

**Regression coverage:** Existing tests continue to verify successful audit/review transitions and reject unrelated domain IDs. A new feature test verifies that neither audit action can change a post already in trash. The independent-process concurrency harness now races a Web moderation-service operation against API trash and asserts that the final post state is trashed.



### C-09 — Comment moderation can race with API post trash

**Severity:** Medium  
**Status:** Corrected on `dev-4`; regression test added; CI pending.

**Finding:** The shared `PostCommentService::moderate()` locked and reloaded the post, then checked for an active post/domain association and management authority. The API post-trash endpoint marks `domain_posts.post_status = 2` but does not trash the association row. Consequently, an owner could still approve or reject a pending comment after the post had entered the trash state. The Web trash flow usually also trashes its association, so the gap was specific to the API lifecycle representation.

**Correction:** After acquiring the shared post lock and rechecking management authority, comment moderation now rejects `post_status = 2` with HTTP 409. This preserves the post-first, comment-second lock order and avoids relying on association state as a proxy for post lifecycle state.

**Regression coverage:** A feature test marks a post as trashed while deliberately leaving its association active, then verifies that the moderation service rejects the transition. The existing test continues to cover trashed domain and association paths.



### C-10 — Post content mutations remained possible after trash

**Severity:** Medium  
**Status:** Corrected on `dev-4`; Web and API regression tests added; CI pending.

**Finding:** The Web editor, revision restore flow, and API update endpoint all serialized on the post row, but did not recheck the post lifecycle state after acquiring that lock. A stale editor request or a caller using the API could therefore modify a post after another request had moved it to trash. Revision restore had the same gap.

**Correction:** Web post update and revision restore now reject `post_status = 2` after locking and reloading the post. API post update returns HTTP 409 for a trashed post after its row lock and authorization check. No content, revision, or metadata write is performed in that case.

**Regression coverage:** Added Web tests for edit and revision-restore rejection, plus an API test that trashes a post and verifies a subsequent update returns 409 while preserving the original title and trash status.

**Locking invariant:** The lifecycle check occurs only after the shared post row lock is held. This prevents a check-then-write race with API/Web trash transitions.
