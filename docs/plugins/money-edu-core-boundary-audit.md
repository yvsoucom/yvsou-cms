# MoneyPlugin and EduPlugin Core Data Boundary Audit

Audit date: 2026-12-20  
Repositories reviewed: `yvsoucom/MoneyPlugin` main and `yvsoucom/EduPlugin` main.  
This is a source-level review of the files listed below, not a runtime or full test audit.

## MoneyPlugin

### Findings

1. **High — accounting logic directly reads and writes unprefixed tables.**  
   `src/Services/Accounting/AccountingService.php` uses `DB::table()` against `alipay`, `account`, `savingslog`, `platformbalance`, `psubbalance`, `psavingslog`, and `yzwp_alipay`. These calls bypass the Core service boundary. In particular, updating `account` and inserting `savingslog` must not mutate Core-owned records under the agreed policy.
2. **High — plugin-owned and legacy table names are inconsistent.**  
   Migrations create names such as `MoneyPlugin_ppaytype`, `MoneyPlugin_platformbalance`, `moneyplugin_currencytype`, and `moneyplugin_psubbalance`, while accounting code queries unprefixed names. This can produce missing-table errors and can accidentally target unrelated Core tables.
3. **Medium — prefix casing is inconsistent.**  
   Some migrations use `MoneyPlugin_` and others `moneyplugin_`. Normalize all plugin-owned table names to lowercase `moneyplugin_*` and update each plugin model and query accordingly.

### Required remediation

- Store payment intents, gateway references, wallet balances, platform balances, and transaction logs in MoneyPlugin-owned `moneyplugin_*` tables.
- Use the authenticated Core user ID as an opaque foreign identifier; do not update Core `users`, `account`, or other Core-owned rows.
- Replace Core table reads with the injected `CorePluginApi` where the required information is part of its supported read contract.
- For gateway callbacks, resolve and update only MoneyPlugin-owned payment records. Verify callback signatures and enforce idempotency using a unique gateway transaction key.
- Do not use an unprefixed external/legacy table such as `yzwp_alipay` unless its ownership and an explicit integration contract are documented.

## EduPlugin

### Findings

1. **High — migration creates unprefixed tables.**  
   `database/migrations/2026_02_13_create_edu_tables.php` creates `domain_questions`, `domain_course_exams`, and `domain_sub_question_choices`. These must be renamed into the `eduplugin_*` namespace; their foreign-key references must be updated consistently.
2. **High — migration and model table names do not match.**  
   Reviewed models map to names such as `EduPlugin_domainCourseExam`, `EduPlugin_domainExamScore`, and `EduPlugin_account`, while the migration creates different unprefixed names. Several model tables appear to have no corresponding migration in the inspected migration file. Reconcile the complete schema before enabling this plugin on a fresh installation.
3. **High — direct Core actor access.**  
   `ExamService` and `ExamController` read `Auth::user()->username`. Plugin code should use `CorePluginApi::currentUser()` and store the stable Core user ID in plugin-owned records, rather than relying on Core's user model shape or username.
4. **High — missing authorization on exam review/grading paths.**  
   The reviewed `ExamController::review()` and `grade()` methods operate on route-bound `ExamScore` records without a visible Core domain authorization check or a check that the current actor is the assigned checker. A user who can resolve another score ID may be able to view or change it unless an external middleware/policy provides the missing protection. Add explicit server-side checks before returning or updating the record.
5. **Medium — domain-scoped operations need Core authorization.**  
   Request-supplied group/domain IDs are used to query plugin records. Before reading domain-scoped data, call `CorePluginApi::visibleDomain()`; before creating or modifying domain-scoped data, require `CorePluginApi::canWriteDomain()`. Never trust a Vue/browser-supplied domain ID by itself.

### Required remediation

- Prefix every EduPlugin-owned table with lowercase `eduplugin_`; keep all foreign keys between EduPlugin tables inside that namespace.
- Use Core user IDs as references in plugin-owned exam/question records. Keep display names as snapshots only where historical attribution requires them.
- Enforce Core domain visibility/write authorization on every controller/service operation, including show, list, review, grade, create, update, and delete.
- Add migrations for every model-backed table and test fresh installation plus upgrade from existing data.

## Enforcement status in Core

The Core branch adds a static audit gate that checks common `DB::table()` access, raw/dynamic database access, direct Core model imports, direct authenticated-user property access, model table mappings, and migration table ownership. It allows explicit plugin-prefixed table access and plugin-owned migration rollbacks.

The scanner is intentionally conservative and is not a sandbox. It cannot guarantee detection of dynamic PHP, reflection, obfuscated calls, or all indirect database access. Plugin code still runs in the Laravel process. Do not treat a passing scan as proof that an untrusted plugin is safe.
