SPDX-FileCopyrightText: 2025 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-FileContributor: Lican Huang
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

# Contributing to yvsou-cms

First off, thanks for taking the time to contribute!

## How to Contribute

We welcome:

- 💻 Code contributions
- 📝 Improvements to documentation
- 🐛 Bug reports and suggestions
- 🌟 Sponsorships

## License for Contributions

By contributing, you agree that your code is licensed under the same terms as the project:

- GPLv3 (default)
- Commercial licensing available for downstream users (no impact on you)

This ensures we maintain consistency and legally protect all contributors.

---

## Running Locally

1. Clone the repository
2. Install dependencies with Composer
3. Configure `.env` and run `php artisan migrate`
4. Start the local dev server: `php artisan serve`


## Database Testing

SQLite is the active database for routine development and automated CI at the current stage.

- The PHP test suite uses SQLite in memory (`DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`).
- Browser tests use a disposable SQLite file under `storage/`.
- Run the application tests with `php artisan test` after configuring the test environment for SQLite.
- The complete installer wizard is included in the SQLite CI test flow.

MySQL and PostgreSQL support remains in the application configuration and migrations. Their installer compatibility checks and database concurrency integration checks are temporarily deferred; they are not part of routine push or pull-request CI. The corresponding GitHub Actions workflows can be run manually with the explicit `run_deferred_checks` input enabled when cross-database testing is resumed.

Do not interpret the temporary CI focus on SQLite as removal of MySQL or PostgreSQL support, or as proof that their compatibility has been fully validated.

---

## Questions?

Email: 📧 yvsoucom@gmail.com

Thank you for supporting open-source sustainability!
