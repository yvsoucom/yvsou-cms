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

The dev-4 tree currently contains 159 files under tests/, including 155 PHP test files. The suite includes database-backed and HTTP-level tests for:

- private/public post visibility, domain membership, grants, and authorization;
- API token scope escalation prevention, scope and expiry validation, token-list secret isolation, owner-only revocation, request audit records, request IDs, and usage review;
- booking ownership, protected uploads, private file downloads, API upload validation, per-user file listing, download authorization, and deletion ownership;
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

The expanded audit, registration improvements, API token and file-security coverage, and installer recovery tests are verified on dev-4 at commit `52b4c9484e0f7465ea23cb909af5bf32fd07016d` (15 December 2026):

- Application test suite: passed. PHP syntax check, generated-test quality guard, route registration, and installation wizard checks all passed; PHPUnit completed with **405 tests passed and 1,219 assertions**.
- Frontend job: passed. Frontend unit tests, production asset build, and **3 Playwright browser tests** passed.
- Database installer compatibility: passed on **MySQL 8.4** and **PostgreSQL 17**.
- SPDX header compliance: passed.

Workflow evidence:
- [Application test suite run 49485624626](https://github.com/yvsoucom/yvsou-cms/actions/runs/49485624626)
- [Database compatibility run 49485624539](https://github.com/yvsoucom/yvsou-cms/actions/runs/49485624539)
- [SPDX compliance run 49485624515](https://github.com/yvsoucom/yvsou-cms/actions/runs/49485624515)

This verification confirms the tests and compatibility checks executed by these workflows; it does not imply that every product feature has exhaustive coverage. The browser suite uses file-backed sessions in CI so Laravel CSRF tokens survive browser login-form requests.

## Authorization boundary audit — group management (15 December 2026)

A focused authorization audit identified group-management routes that required authentication but did not verify ownership or management authority for the requested group. The following protections are now in place on dev-4:

- A dedicated group-manager middleware protects group visibility changes, membership approval screens/actions, group broadcasts and direct group messaging, and the related invite/audit actions.
- Authorization follows the existing `canUpdateDomainRights()` policy, preserving the configured `adminHasAllRights` behavior and the domain-owner check.
- Membership approval updates only pending (`checked = 2`) records; a crafted approval request cannot clear a blocked (`checked = 1`) membership.
- The web leave-group path now preserves blocked membership records instead of allowing a blocked user to delete the restriction and rejoin.

`tests/Feature/Group/GroupAuthorizationTest.php` covers outsider denial, owner access, administrator access under the enabled admin-rights configuration, pending-only approval, and blocked-member leave denial.

Verification for commit `b804004425711e7cc09506b978e193a3a304b059`:

- Application test suite: passed, **410 tests and 1,231 assertions**. PHP syntax, generated-test quality guard, route registration, and installer wizard checks passed.
- Frontend unit tests and production build: passed; **3 Playwright browser tests** passed.
- SPDX header compliance: passed.
- Database installer compatibility (MySQL 8.4 / PostgreSQL 17): workflow run was still pending at the time this section was written; no compatibility result is claimed here.

Workflow evidence:
- [Application test suite run 49487027125](https://github.com/yvsoucom/yvsou-cms/actions/runs/49487027125)
- [Database compatibility run 49487027061](https://github.com/yvsoucom/yvsou-cms/actions/runs/49487027061)
- [SPDX compliance run 49487027092](https://github.com/yvsoucom/yvsou-cms/actions/runs/49487027092)
