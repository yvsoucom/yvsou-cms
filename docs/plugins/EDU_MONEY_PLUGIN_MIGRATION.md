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
