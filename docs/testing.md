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

Use a disposable test environment. Never run `RefreshDatabase` tests against a production database. PHPUnit uses SQLite in-memory storage and array cache/session drivers. Browser tests need a session driver that persists between HTTP requests; the CI Playwright job therefore uses the file session driver so Laravel CSRF tokens survive the login form POST.

## Existing behavior-focused coverage

The suite includes database-backed and HTTP-level tests for:

- private/public post visibility, domain membership, grants, and authorization;
- API token scopes, token revocation, request audit records, request IDs, and usage review;
- booking ownership, protected uploads, private file downloads, and installer access;
- WebSocket authentication, event dispatch, disabled-by-default behavior, and network policy;
- SMTP password encryption, blank-password preservation, and admin form redaction;
- remote API endpoint authorization and HTTPS host allowlisting;
- updater archive traversal, database backup, and preservation behavior.

## Tests strengthened in this audit

The following weak smoke-test classes were replaced with behavior assertions:

- `UserTest`: admin role, serialized secret-field hiding, and admin paper-management policy;
- `UserServiceTest`: user creation/password hashing, email verification reset, lookup, and deletion;
- `PostServiceTest`: persisted post metadata getters and missing-record behavior;
- `DomainServiceTest`: localized title/description lookup and child-ID retrieval;
- `SearchServiceTest`: title/content keyword matching and author-scoped search;
- `RightsServiceTest`: individual domain permission-bit semantics and unknown permission denial;
- `CommentServiceTest`: comment counts, author checks, reply counts, and child-comment selection;
- `LocaleServiceTest`: supported language IDs, native names, and current locale mapping;
- `CacheClearServiceTest`: framework cache and compiled-view removal without deleting unrelated files;
- `WebSocketSupervisorTest`: disabled/invalid-driver rejection and Workerman/Swoole config generation;
- `AutoUpdaterServiceTest`: successful/failed release lookup, outdated-version calculation, and malformed release handling.

Frontend behavior tests now also cover jQuery global setup and application bootstrap. The Playwright authentication suite checks invalid credentials as well as login-page rendering and password-recovery navigation.

## Known test-quality debt

The initial repository-wide audit found a large legacy set of reflection-generated tests. The sampled tests instantiate classes, invoke public methods with synthetic arguments, and accept any thrown exception as a passing assertion. This is not behavioral coverage and can conceal defects or trigger unintended side effects. The code search returned 100 matching files (its result cap), so this category is at least that large across the searched repository snapshot; it has not yet been fully migrated.

The service suite originally had 21 concrete classes inheriting from `ServiceContractTestCase`. Ten have now been converted to behavior-focused tests; the remaining generic service tests still provide only shallow class/signature checks. They should be replaced incrementally with targeted unit and database-backed feature tests. Do not interpret the number of test files or passing smoke tests as proof of feature coverage.

## CI verification

The latest full application and database compatibility workflows passed at code commit `673e96286b1bd18dcabf024e1255f2892ad79ead`:

- **PHP:** syntax lint, route registration, installer wizard, and complete PHPUnit suite — 434 tests passed, 1,267 assertions;
- **Frontend:** 3 Vitest tests passed, production build succeeded, and 3 Playwright browser tests passed;
- **Database compatibility:** complete installer and schema verification passed on MySQL 8.4 and PostgreSQL 17;
- **SPDX header compliance:** passed.

The browser suite initially exposed HTTP 419 because the in-memory session driver does not persist CSRF session state across HTTP requests. The CI browser job now uses file-backed sessions; the login rejection test remains enabled and passes. Verified runs: [Application test suite](https://github.com/yvsoucom/yvsou-cms/actions/runs/49455705938) · [Database compatibility](https://github.com/yvsoucom/yvsou-cms/actions/runs/49455705906).

The repository-wide reflection-smoke-test migration is not complete; the counts above describe the current verified suite, not complete behavioral coverage of every feature.
