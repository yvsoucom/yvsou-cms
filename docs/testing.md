# Testing guide and current coverage assessment

## Commands

Run the full application suite, not only API tests:

~~~bash
composer install
php artisan test
~~~

For frontend validation:

~~~bash
npm ci
npm run build
~~~

Use a disposable test environment. Do not run RefreshDatabase tests against a production database. A local .env.testing should use SQLite in-memory storage, array cache/session drivers, and a dedicated testing APP_KEY.

The GitHub Actions application workflow performs Composer validation/install, PHP syntax linting, route registration, the complete PHPUnit suite, and a frontend production build.

## Behavior-focused coverage added in this review

The branch now includes behavior tests for:

- private/public post visibility and membership/grant cases;
- API request audit records, request IDs, and admin-only usage review;
- token scope escalation prevention;
- booking ownership, upload restrictions, and private file downloads;
- WebSocket bearer-token scope checks, event dispatch, and disabled-by-default startup;
- SMTP password encryption, blank-password preservation, and admin form redaction;
- remote API endpoint authorization and HTTPS host allowlisting;
- updater archive traversal protections.

## Existing test-suite limitations

A review of the existing test files found a large legacy group of reflection-generated smoke tests. Many instantiate a class, invoke public methods with synthetic arguments, and treat any thrown exception as a successful assertion. Those tests do not prove that the methods work correctly.

There are also 22 service test files inheriting from ServiceContractTestCase; these primarily verify class loading and method signatures rather than service behavior.

These tests have not been counted as meaningful behavioral coverage in this review. They should be replaced incrementally with focused unit and database-backed feature tests. The presence of a test file is not evidence that the corresponding feature has been fully tested.

## Current execution status

The SPDX header workflow has passed on the branch. The full application workflow has repeatedly ended with GitHub Actions startup_failure before creating any jobs. Therefore, the complete PHPUnit suite, repository-wide CI PHP lint, and frontend build have not yet produced a pass/fail result.

Selected newly changed PHP files were syntax-checked locally with PHP 8.4.24. This is a limited syntax check, not a substitute for running Composer, PHPUnit, migrations, and the frontend build.
