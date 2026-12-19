<!-- SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd. -->
<!-- SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary -->

# EduPlugin and MoneyPlugin Security Audit

Audit basis: public `main` branches inspected on 2026-12-20.

- EduPlugin: `813ac9481611214e4b94494be08d36b9945527a7`
- MoneyPlugin: `a59ab47a141a17916c44a7d0462d1d9fb109cf9a`

This is a source review, not a runtime penetration test. Findings below are based on the inspected source and should be revalidated against the next commits before release.

## Executive summary

Neither plugin currently satisfies the proposed plugin data-access policy. Both should remain **not approved for production enablement under the new policy** until the blocking findings are fixed and tests pass.

## EduPlugin

### Critical / high priority

1. **Exam grading lacks object-level authorization — high.**
   - `src/Http/Controllers/ExamController.php`, `grade()`: validates score/comments and updates the route-bound `ExamScore`, but does not verify that the current user is an authorized checker for that score/domain.
   - `review()` similarly loads a score by route binding without a visible ownership/checker authorization check.
   - Required: authorize the exact exam score and domain via a trusted Core permission service plus EduPlugin policy; reject unauthorized access before returning or mutating the record.

2. **Question mutation lacks a visible domain authorization check — high.**
   - `src/Http/Controllers/QuestionController.php` delegates create/update/delete to `QuestionService`, but the inspected controller/service path does not establish that the current user can manage the supplied `groupId/domainID`.
   - `updateQuestion()` and `deleteQuestion()` act on a question ID without first constraining the question to an authorized domain.
   - Required: resolve the question-to-domain association and authorize the current user for that domain in the service layer before every mutation.

3. **Question deletion can remove shared/referenced data — high.**
   - `src/Services/QuestionService.php`, `deleteQuestion()`: destroys the Question and deletes association/subquestion rows without checking whether other exams/domains reference the question.
   - Required: delete only the domain association when appropriate; delete the shared question only after proving no remaining references, inside a transaction.

### Medium priority / compatibility

4. **Route/controller mismatch.**
   - `routes/routes.php` imports `Edu\\Http\\Controllers\\...`, while controllers declare `Plugins\\EduPlugin\\Http\\Controllers`.
   - Routes refer to `QuestionController@index` and `edit`, which are not present in the inspected controller; the controller instead has `show`, `create`, `store`, `update`, and `destroy`.
   - `EduServiceProvider` loads `__DIR__.'/Http/routes.php'`, while the repository tree contains `routes/routes.php`; it also loads migrations from `__DIR__.'/database/migrations'`, while the migration is at the plugin-root `database/migrations`.
   - Required: align provider paths, namespaces, route actions, and actual controller methods; add route boot tests.

5. **Migration/model/service schema mismatch.**
   - The inspected migration creates `domain_questions`, `domain_course_exams`, and `domain_sub_question_choices` with snake_case columns.
   - Services/models use names such as `questionid`, `domainID`, `questionType`, and additional domain/course tables not created by this migration.
   - Required: reconcile every model's table/key/column mapping with a complete migration set and test fresh install plus upgrade.

6. **Plugin-owned models access Eloquent directly.**
   - Services use plugin models directly (for example `Question::create()`, `ExamScore::where()`, and `DomainCourseExam::...`). This is plugin-owned data, so the business/service separation is directionally appropriate, but under the adopted policy the repositories/models must be behind the Core plugin-scoped storage contract. Direct Eloquent access will be blocked by the current static admission policy until migrated.

## MoneyPlugin

### Critical / high priority

1. **Direct writes to Core-owned account/payment data — critical.**
   - `src/Services/Accounting/AccountingService.php` (1,388 lines) repeatedly uses `DB::table('account')` to read and mutate user balances, and accesses `alipay` / `yzwp_alipay` records directly.
   - These are Core-owned financial/account/payment records. The plugin must not update them through SQL. This bypasses Core's balance invariants, authorization, audit trail, and transaction ownership.
   - Required: replace with narrow Core financial/payment service operations. Do not expose generic account update methods. The Core operation must own atomicity, validation, idempotency, and audit logging.

2. **Direct DB facade and raw SQL throughout accounting — critical.**
   - AccountingService uses direct DB table operations for reads, increments, updates, inserts, and transactions, including raw `DB::raw(...)` expressions.
   - No plugin can be approved under the agreed policy while this access remains. Do not simply replace the facade with a generic storage query builder for Core-owned tables.

3. **Webhook/accounting retry safety needs proof — high.**
   - `PaymentCoordinator::handleWebhook()` forwards successful provider results to accounting, and `accountingComplete()` calls both `semRecharge()` and `directMoneyPay()`.
   - The inspected coordinator does not itself enforce a durable unique event/transaction claim before dispatch. Verify each gateway's signature/amount/currency/order validation and add an atomic idempotency record/claim in Core before any balance mutation. Repeated or concurrent webhook delivery must never credit/debit twice.

### Medium priority / compatibility

4. **Plugin table naming and accounting code disagree.**
   - Plugin models/migrations use prefixed names such as `MoneyPlugin_platformbalance` and `MoneyPlugin_psubbalance`.
   - AccountingService issues operations against unprefixed `platformbalance`, `psubbalance`, and `psavingslog` (and other legacy names).
   - This can target legacy/Core tables or fail against a clean plugin installation. Reconcile table ownership and names before any migration or data conversion. Do not blindly rename live tables without a data migration plan.

5. **Accounting service is oversized and mixes responsibilities.**
   - The 1,388-line service combines gateway-specific settlement, Core account mutations, platform accounting, logs, and transaction handling.
   - Split plugin business orchestration into focused services, while keeping Core balance mutation and payment settlement inside Core-owned service contracts.

6. **Migrations require Core-managed migration support.**
   - The plugin has its own migration files and uses `Schema::create`. This is not compatible with the current admission gate. Migrations must be declared/registered through the Core plugin migration contract and limited to registered plugin-owned tables.

## Required remediation order

1. **Do not enable MoneyPlugin for production financial operations** until Core-owned balance/payment mutations are moved behind Core services and webhook idempotency is proven.
2. Fix EduPlugin's object-level authorization and shared-question deletion behavior.
3. Fix both plugins' route/provider/migration/schema inconsistencies.
4. Implement Core plugin-scoped storage and migration APIs; keep plugin-specific domain services and repositories.
5. Migrate plugin-owned data access to plugin repositories using that API; migrate Core reads/writes to explicit Core service contracts.
6. Add tests for unauthorized access, cross-domain ID substitution, duplicate/concurrent webhooks, transaction rollback, fresh install, and upgrade.
7. Re-run AST audit, static analysis, and integration tests. A passing static audit alone does not establish sandbox isolation.

## Scope limitations

This review did not execute the applications, migrations, payment provider sandbox flows, or automated test suites. It did not verify production database contents or the complete behavior of every gateway SDK. Findings requiring those checks are explicitly marked for verification rather than assumed safe.
