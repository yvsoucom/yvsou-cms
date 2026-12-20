<!--
SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
-->

# EduPlugin and MoneyPlugin migration blueprint

This is the implementation contract for the first two reference application plugins. It supplements the REST API plugin contract, language-neutral runtime contract, plugin instance management, runtime deployment, and supervisor protocol. It does not claim that the isolated runtime is already deployable; activation remains blocked until the full runtime acceptance suite passes.

## Non-negotiable boundaries

1. Core is the only owner of Core tables. A plugin must never connect to the Core database, import Core Eloquent models, issue SQL against Core tables, or load Core PHP classes.
2. A plugin communicates with Core-owned data and operations only through documented, versioned Core REST APIs.
3. A plugin owns its business data in its own dedicated database and credentials. The database is not shared with Core or another plugin.
4. Core user IDs are opaque foreign references in plugin data. They are not foreign-key constraints into Core tables. The plugin may store a Core user ID received from an authenticated Core API response, but may not resolve it with SQL.
5. Core authenticates the user, checks object-level permissions, and decides which plugin operations may be invoked. Plugin-side checks are additional business validation, not a replacement for Core authorization.
6. The browser never connects directly to a plugin host. User-facing plugin requests pass through the Core gateway, which resolves the destination from the trusted runtime registry.
7. No plugin-specific bearer token, API key, or second identity system is introduced. The browser uses the existing Core user session/bearer credential to call Core. Core does not forward that bearer credential to the plugin. The trusted gateway conveys only the minimum authenticated actor context required by a plugin over the private authenticated runtime channel.
8. Plugin activation remains unavailable until the isolated runtime, secret broker, migration runner, gateway, runtime identity verification, and acceptance tests are implemented and installed.

## EduPlugin target

### Functional scope

- Course, unit, knowledge, question, question-choice, sub-question, exam, exam-question assignment, exam attempt, and exam score workflows.
- Question/exam authoring requires explicit Core-authorized roles/capabilities.
- Exam taking is limited to the authenticated actor and the exam's publication/availability rules.
- Score and attempt records are immutable or corrected through auditable compensating records; ordinary users cannot edit another user's attempts or scores.
- The plugin can display its UI through the declared YVSOU presentation contract. It does not load Laravel providers, routes, Blade views, migrations, or PHP shortcodes into Core.

### EduPlugin-owned data

All course/exam/question domain tables and plugin operational tables live in the EduPlugin database. Tables should include, at minimum:

- `edu_courses`
- `edu_units`
- `edu_knowledge`
- `edu_question_types`
- `edu_questions`
- `edu_question_choices`
- `edu_sub_questions`
- `edu_sub_question_choices`
- `edu_exams`
- `edu_exam_questions`
- `edu_exam_attempts`
- `edu_exam_answers`
- `edu_exam_scores`
- `edu_migrations` (plugin migration ledger)

Store creator, owner, examiner, and candidate identities as Core user ID values. Do not copy Core usernames, email addresses, roles, or password hashes into the plugin database unless a specific display requirement is approved; retrieve display data through Core APIs and cache only non-sensitive, short-lived fields where necessary.

### Core REST API dependencies

Use only existing documented Core endpoints or add narrow Core endpoints with normal Core policies for:
- current authenticated actor profile and opaque user ID;
- user display information needed for a screen;
- role/capability checks where a plugin action requires a Core-owned permission;
- any Core-owned content or user operation explicitly approved for this plugin.

Do not create a generic endpoint that accepts arbitrary table names, SQL, model names, or mass assignment. EduPlugin owns its course and exam business rules and data; Core owns identity and authorization.

## MoneyPlugin target

### Functional scope

- Payment intent/order creation, provider checkout initiation, provider callback/webhook verification, payment settlement, refunds, wallet/credit balance, deposits, withdrawals where supported, fees, exchange rates, savings/ledger history, and administrator reconciliation.
- Payment provider secrets remain in MoneyPlugin runtime secret storage and are never placed in manifests, source code, browser payloads, URLs, argv, environment variables, or logs.
- Provider webhooks are verified using provider-specific signatures and replay/timestamp controls. A browser redirect is never proof of payment.
- Every financial mutation is idempotent and has a unique external/provider reference. Repeated callbacks cannot credit twice.
- Use integer minor units or fixed-precision decimal values; never binary floating point for money.
- Ledger entries are append-only. Corrections use compensating entries, not silent edits or deletes.
- Use transactional posting, unique constraints, immutable audit events, and reconciliation jobs. External provider calls must not be performed while holding a database transaction open.
- The plugin must not claim settlement until the provider's server-to-server result has been verified and the ledger posting has committed.

### MoneyPlugin-owned data

MoneyPlugin owns its entire financial domain database, including:
- `money_accounts` (keyed by opaque Core user ID, not a Core account row);
- `money_wallets` / `money_balances` (if multiple balance types are required);
- `money_ledger_accounts`;
- `money_ledger_transactions`;
- `money_ledger_entries`;
- `money_payment_orders`;
- `money_payment_attempts`;
- `money_provider_events` (deduplicated webhook/event inbox);
- `money_refunds`;
- `money_payouts` / `money_withdrawals` where enabled;
- `money_fee_rules`;
- `money_exchange_rates`;
- `money_savings_records` or other product-specific sub-ledgers;
- `money_reconciliation_runs`;
- `money_audit_events`;
- `money_migrations` (plugin migration ledger).

All balances and financial history are derived from or reconciled against MoneyPlugin-owned ledger data. Do not update Core `account`, `savingslog`, `platformbalance`, `userbalance`, or any other Core table. Do not read those tables either. If legacy MoneyPlugin code relies on such tables, replace that dependency with plugin-owned data and a controlled one-time migration from an authorized export. Do not leave a compatibility write path into Core.

### Core REST API dependencies

Core APIs may provide:
- authenticated actor identity and account status;
- user existence/status checks for a Core user ID;
- Core authorization decisions for MoneyPlugin administration and user operations;
- display-only user information where required.

Core must not own or mirror MoneyPlugin balances or ledger entries. Core APIs must not expose a generic balance mutation endpoint. MoneyPlugin owns financial calculations and ledger posting within its database; Core owns authentication and permission policy.

### Payment security requirements

- Keep provider credentials isolated to MoneyPlugin and scoped to the exact provider/account/environment.
- Verify provider webhook signatures against the raw request body and configured provider key; enforce timestamp windows and event ID uniqueness.
- Persist the raw provider event only after size limits and secret/PII redaction policy; encrypt or minimize sensitive fields.
- Separate pending, authorized, captured/settled, failed, refunded, disputed, and reversed states.
- Use an outbox/inbox pattern for provider calls and event processing; reconcile ambiguous timeouts instead of retrying a charge blindly.
- Require administrator authorization and step-up confirmation for sensitive payout/refund/configuration actions.
- Never expose provider credentials or internal ledger details in public UI/API responses.
- Until these controls and the isolated runtime exist, MoneyPlugin must remain disabled.

## WordPress and legacy Laravel migration method

For each plugin, first inventory every model, migration, route, controller, service, event, scheduled task, shortcode, view, upload, external API, and database table. Classify each dependency as:
- plugin-owned business data: migrate into the plugin database;
- Core-owned identity/authorization/content: replace with a Core REST API call;
- presentation: replace with a declared YVSOU UI contribution;
- framework integration: move into the isolated plugin adapter;
- unsupported or unsafe behavior: remove or redesign.

Do not mechanically rename legacy tables and assume they are isolated. A migration is complete only when static inspection and runtime tests show that no Core DB connection, Core model, Core filesystem path, Core application key, or cross-plugin secret is reachable.

## Required implementation sequence

1. Freeze the legacy in-process providers/routes/migrations as non-loadable; remove any activation path that could execute them in Core.
2. Inventory EduPlugin and MoneyPlugin source and schema, including every direct Core table reference.
3. Define and version the Core REST endpoints and the private gateway actor-context contract. Add only narrowly scoped Core APIs.
4. Port EduPlugin first: plugin-owned schema, Core API client, isolated service, UI manifest, migrations, tests.
5. Port MoneyPlugin next: plugin-owned financial schema and ledger, Core API client, payment-provider adapters, webhook inbox/idempotency, reconciliation, tests.
6. Implement and deploy the approved isolated runtime and plugin-owned migration runner; do not run plugin migrations in Core.
7. Verify runtime identity, package digest, deployment generation, database credential version, and health before routing.
8. Run cross-boundary negative tests proving neither plugin can access Core SQL or another plugin's database.
9. Enable each plugin only after administrator activation and all checks pass.

## Acceptance tests

### Shared
- Plugin package installation and inspection never execute plugin PHP in Core.
- No provider, route, middleware, command, view, event listener, migration, or service binding from either plugin is registered in Core.
- Static scans and integration tests find no Core database DSN, Core DB connection name, Core Eloquent model import, or direct Core table query in either plugin.
- Each plugin runtime can connect only to its own database.
- Core API calls reject missing/invalid user authentication and enforce object-level permissions.
- The browser cannot choose a plugin destination URL or bypass the Core gateway.
- Disabled, missing, unhealthy, stale-generation, or unverified plugin runtimes are not routed.

### EduPlugin
- A candidate cannot read or change another candidate's attempts or scores.
- Question authoring and exam administration require the intended Core-authorized capability.
- Exam submission is idempotent and cannot be replayed to alter a submitted attempt.
- All course/exam/question/attempt/score writes remain in EduPlugin's database.

### MoneyPlugin
- No code path reads or writes Core financial/account tables.
- Duplicate webhooks and repeated client submissions cannot post a second ledger credit/debit.
- Invalid signatures, stale timestamps, unknown provider accounts, and replayed event IDs are rejected.
- Ledger entries balance according to the configured accounting model and are immutable after posting.
- Provider timeouts are reconciled without duplicate charges or credits.
- Refund, payout, and administrator actions are permission-checked and audited.
- Financial totals reconcile to provider reports and MoneyPlugin ledger records.

## Current status

The legacy repositories still contain Laravel service providers and in-process assumptions. In particular, the legacy MoneyPlugin accounting service directly queries and mutates tables such as `account`, `savingslog`, and `platformbalance`; this is prohibited in the target architecture and must be removed, not wrapped. The legacy EduPlugin provider loads routes, views, and migrations into Laravel Core; this must also be removed from the Core execution path.

This document is a target and migration checklist, not a claim that either plugin is already migrated or safe to activate. Both remain disabled until the implementation and acceptance tests above are complete.


## Source audit findings (2026-12-20)

The following findings were verified against the current `main` trees of the EduPlugin and MoneyPlugin repositories. They are concrete blockers, not hypothetical risks.

### EduPlugin

- `src/EduServiceProvider.php` calls Laravel `loadRoutesFrom`, `loadViewsFrom`, and `loadMigrationsFrom`. Registering this provider in Core executes plugin integration inside the Core Laravel process and violates the isolation boundary.
- `routes/routes.php` declares Laravel routes and imports plugin controllers directly. These routes must become versioned plugin HTTP operations behind the Core gateway; they must not be loaded into Core's router.
- `src/Http/Controllers/QuestionController.php` extends `App\\Http\\Controllers\\Controller`, injects Laravel services, uses request validation, redirects, and Blade views. This controller is not a language-neutral isolated-runtime entry point.
- `src/Services/QuestionService.php` calls `auth()->user()` and uses Eloquent models directly. Actor identity must instead arrive as trusted gateway context, and persistence must target only the EduPlugin database.
- `src/Models/UserAlias.php` maps to the legacy table `EduPlugin_account`. This is a Core/legacy identity dependency and must be replaced with a Core REST lookup or a deliberately minimized plugin-owned display cache; no direct SQL access is permitted.
- `database/migrations/2026_02_13_create_edu_tables.php` creates generic legacy names such as `domain_questions`, `domain_course_exams`, and `domain_sub_question_choices`. The migration must be redesigned as a plugin-owned migration set with collision-resistant `edu_*` names, and it must run only against EduPlugin's dedicated database.
- The checked-in `plugin.json` advertises PHP shortcode handlers. Those handlers cannot be executed by Core; replace them with declarative UI contributions and gateway operations.

### MoneyPlugin

- `src/PluginServiceProvider.php` checks an `enabled.flag`, then loads Blade views, Laravel routes, migrations, and publishes configuration into the Core application. A file flag is not a security boundary. This provider must not be registered or executed by Core.
- `routes/routes.php` registers Laravel routes and imports controllers. Its admin groups use middleware strings such as `auth`, `verified`, and `role:admin`; these Core middleware assumptions must be replaced by Core gateway authorization decisions plus plugin-local business validation.
- `src/Services/Accounting/AccountingService.php` queries a legacy `alipay` table and derives user/seller data from it. The full service contains legacy accounting flows and requires line-by-line table-access classification before any port. It must not be retained as a compatibility layer.
- `database/migrations/2025_08_09_000001_create_platformbalance_table.php` creates `MoneyPlugin_platformbalance` with `float` monetary columns. This is not an acceptable ledger/balance design: use integer minor units or fixed precision, transactionally posted immutable ledger entries, and plugin-owned tables.
- `config/alipay.php`, `config/paypal.php`, and `config/wechatpay.php` read provider secrets from process environment. In the target runtime, provider secrets must be delivered through the protected secret broker and never placed in a browser response, plugin manifest, command line, or logs.
- `plugin.json` advertises PHP shortcode handlers. Replace them with declarative UI contributions; do not execute shortcode PHP in Core.
- The repository contains an `enabled.flag`. Do not treat this file as authoritative activation state. Core's signed/verified deployment registry and supervisor state must control whether the gateway routes to a running plugin.

### Repository write-access status

The connected GitHub integration can fetch files and recursive Git trees from both plugin repositories, but GitHub returned HTTP 403 when creating a branch in either repository. No changes have been made to EduPlugin or MoneyPlugin. Keep the existing source unchanged until write access is restored; do not bypass branch protection or write to their default branches as a workaround.

### Immediate remediation order

1. Keep both plugin providers out of Core's provider registration and keep both plugins disabled.
2. Remove/disable all legacy in-process activation paths in Core; do not rely on `enabled.flag`.
3. Port EduPlugin's identity lookup and domain schema before exposing any route.
4. Redesign MoneyPlugin's accounting model before porting payment callbacks; the existing float-based platform balance table is not reusable as a ledger.
5. Implement the isolated runtime and protected secret broker before either plugin can be activated.


### Deeper MoneyPlugin accounting-service scan

A full-file scan of `src/Services/Accounting/AccountingService.php` found direct SQL references to all of the following legacy tables:

- `alipay`, `yzwp_alipay`
- `account`
- `savingslog`
- `platformbalance`
- `psubbalance`
- `psavingslog`

The service performs direct balance updates and reads, writes user and platform history rows, and wraps some groups of mutations in Laravel database transactions. A transaction alone does not make this safe: the code is coupled to legacy/Core-owned tables, and its balance-update model is not a substitute for an append-only double-entry ledger. These table dependencies must be fully replaced; do not selectively redirect only the writes while leaving reads in Core.

The existing `platformbalance` migration also stores monetary values in floating-point columns. This confirms that MoneyPlugin needs a new schema and a reviewed migration plan rather than a table rename. During migration, reconcile imported balances against source records and provider statements before enabling any money movement.


### Additional source findings (2026-12-20)

#### EduPlugin authorization and schema defects

- QuestionController update() and destroy() mutate records using a question ID without checking that the question belongs to the route groupId, that the actor owns it, or that the actor has an authoring capability. The route includes groupId, but these mutation methods do not receive or enforce it. This is an object-level authorization gap.
- ExamController review() loads an ExamScore and related exam without enforcing that the authenticated actor is an authorized examiner for that score. grade() updates the score without checking an examiner/admin capability or score ownership. Authentication middleware alone is insufficient.
- ExamController index() and filter() scope by checker and username, but this is not a substitute for an explicit Core authorization policy and opaque actor ID contract. The review() and grade() paths are not equivalently scoped.
- QuestionService deleteQuestion() deletes the question and related rows in separate operations without a transaction. A failure between deletes can leave inconsistent domain state. The current service also uses legacy model/table conventions.
- The migration creates domain_questions with primary key id, but Question.php maps to EduPlugin_domainquestion with primary key questionid. domain_course_exams is created by the migration, while DomainCourseExam.php maps to EduPlugin_domainCourseExam; the migration column names also differ from the model's legacy field names. The migration and model layer do not describe the same schema.
- EduServiceProvider points loadRoutesFrom() at src/Http/routes.php, while the repository tree contains routes/routes.php and no src/Http/routes.php. Repairing this by loading routes in Core is not acceptable; route handling must move behind the isolated plugin gateway.
- routes/routes.php nests another web/auth middleware group inside an outer group already carrying those middleware and declares an additional /edu/exams route inside the /edu prefix. This creates duplicated route semantics and reinforces dependency on Core's Laravel router.

#### MoneyPlugin payment and accounting defects

- The repository tree has no src/Services/PayMethod/PaymentService.php, but WebhookController type-hints that class. The webhook path is not demonstrably runnable from the checked-in main tree.
- PaymentCoordinator is present but WebhookController does not use it. Provider detection relies on headers or payload fields, then calls provider-specific handling and legacy accounting. Provider identity must be established by provider-specific verification, not inferred from untrusted request shape.
- PaymentCoordinator accountingComplete() calls both semRecharge() and directMoneyPay() for the same trade reference. There is no demonstrated single durable idempotency record guaranteeing one settlement across retries and concurrent deliveries.
- PayController rechargeHandle(), rechargeSemHandle(), and directpayHandle() validate inputs but do not create a durable payment order or invoke a provider; they are incomplete handlers.
- AlipayController pay() constructs a test order number from the current time and hard-codes a test subject and amount. notify() verifies the provider payload but shows no durable order lookup, amount/currency comparison, event deduplication, or ledger posting.
- WeChatPayController pay() accepts amount directly from the request with a default. Its callback does not show order-to-amount/currency binding or durable idempotent settlement.
- PayPalController createPayment() hard-codes a USD amount. Its success handler captures the order and renders a success view, but does not show durable ledger posting or enforce an order binding.
- StripePaymentController reads a secret from Laravel config or env(), converts a floating-point request amount to cents with intval(amount * 100), and accepts a client-supplied payment source. It returns raw provider response data on failure and includes exception messages in responses. No order/idempotency binding or ledger settlement is shown.
- The platformbalance migration creates MoneyPlugin_platformbalance with float fields, while AccountingService queries unprefixed platformbalance and expects different columns such as newsem, semincome, rmbincome, and usdincome. It also queries unprefixed psubbalance and psavingslog while migrations use MoneyPlugin_-prefixed tables and different column shapes.
- The psavingslog migration uses a numeric transactionno primary key and floating-point amount; AccountingService generates string references such as TXN... and writes a different field set. This is a concrete migration/runtime mismatch.
- PluginServiceProvider publishes provider config into the Core config directory. This must be removed; isolated plugins must not publish or mutate Core configuration.

#### Audit disposition

EduPlugin has trust-boundary violations plus authorization and schema correctness defects. MoneyPlugin has trust-boundary violations, legacy/Core financial-table coupling, incompatible schema, incomplete or disconnected payment paths, and missing evidence of safe webhook settlement. Neither repository's current main branch is eligible for activation. These are static source findings; no runtime or integration test has been run in this audit pass.
