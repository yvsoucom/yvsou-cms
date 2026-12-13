SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-FileContributor: Lican Huang
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

# YVSOU-CMS Installation and Update Guide

YVSOU-CMS uses a browser-based installer. The intended experience is similar to WordPress: upload or extract the release package, open the installation page, enter the site and database settings, and let the application prepare its database schema.

## 1. Server requirements

- PHP 8.2 or later and the PHP extensions required by Laravel and your selected database driver.
- MySQL, PostgreSQL, or SQLite.
- A web server whose document root points to the package's `public/` directory.
- Write access for the application to `.env`, `storage/`, and `bootstrap/cache/` during installation and operation.
- HTTPS is strongly recommended, especially for the administrator account and installation process.

The normal release package should include Composer runtime dependencies (`vendor/`) and compiled frontend assets. Composer and Node.js should not be required on the production server for a standard packaged installation.

## 2. Prepare the database

Create an empty database using your hosting control panel or database administrator. Create a database user and grant it the permissions needed to create, alter, index, and access tables in that database.

You do **not** need to create CMS tables manually. You do **not** need to import `install.sql`, `install57.sql`, or any other SQL dump.

For SQLite, ensure the application can create and write the configured database file and its parent directory.

## 3. Upload the release package

1. Download the YVSOU-CMS release package and its checksum file from the project's GitHub Releases page.
2. Verify the package checksum before extracting it.
3. Upload and extract the package on your server.
4. Configure the web server document root to the package's `public/` directory.
5. Ensure `storage/` and `bootstrap/cache/` are writable by the PHP process.

Do not expose the project root, `.env`, `vendor/`, or other application source directories directly through the web server. Only the `public/` directory should be web-accessible.

## 4. Run the browser installer

Open:

```text
https://your-domain.example/install
```

Follow the installer steps:

1. Select the site language and enter the site name and URL.
2. Select MySQL, PostgreSQL, or SQLite and enter the database connection details.
3. Let the installer verify the connection and prepare the application configuration.
4. Run the database migration step. Laravel migrations create the required CMS tables and record the applied migration versions.
5. Create the initial administrator account.
6. Complete installation and sign in to the administration dashboard.

The installer generates an application encryption key when one is not already configured. It must preserve an existing key during upgrades; changing it can invalidate encrypted data and sessions.

If the installer reports a database connection or migration error, check the database credentials and permissions and review the Laravel log in `storage/logs/`. Do not try to fix the problem by importing an SQL dump.

## 5. After installation

- Sign in with the administrator account created during setup.
- Configure mail delivery and other site settings in the administration area.
- Configure HTTPS and production server settings.
- Install only the plugins and themes you need. Plugins and third-party themes are separate extensions and are not included in the core package.
- Remove any temporary installation access if the deployment instructions for your release require it. The installation lock should prevent a second installation.

## 6. Updating an existing site

**Always back up before updating.** At minimum, back up the database, the existing `.env`, user-uploaded files, and any locally installed plugins or themes.

The safe update sequence is:

1. Read the release notes and confirm that the release supports your current CMS version, PHP version, and database engine.
2. Put the site into maintenance mode or otherwise prevent writes during the update.
3. Back up the database and files listed above and verify that the backup can be restored.
4. Deploy the new core source package without overwriting `.env`, user uploads, or separately installed plugins and themes.
5. Run the release's database migrations. Migrations apply only schema changes not yet recorded in the migrations table; never import a fresh-install SQL dump over an existing site.
6. Clear/rebuild Laravel caches as directed by the release notes.
7. Check the site, administrator login, key pages, and API endpoints before returning the site to normal operation.

Do not delete or recreate the production database during an update. Do not run `migrate:fresh` on a live site.

### About one-click updates

The administrator-facing updater now verifies release checksums, takes a database and application-file backup, enables maintenance mode, applies migrations, and attempts rollback if deployment fails. It is still an alpha feature and must be tested on a staging copy before production use.

The administrator updater verifies the release SHA-256 checksum and creates a retained backup before deployment. SQLite backups use the configured file database. MySQL automatic rollback requires the server's `mysqldump` and `mysql` command-line clients; PostgreSQL requires `pg_dump` and `pg_restore`. If the required backup utility is unavailable or the backup cannot be verified, the updater refuses to modify application files. Backups are stored under `storage/app/update-backups/`; protect this directory because backups contain configuration and database data.

## 7. Check release integrity

Download the release archive and `checksums-sha256.txt` from the same GitHub Release.

On Linux:

```bash
sha256sum yvsou-cms-<version>.zip
```

On macOS:

```bash
shasum -a 256 yvsou-cms-<version>.zip
```

On Windows PowerShell:

```powershell
Get-FileHash yvsou-cms-<version>.zip -Algorithm SHA256
```

Compare the result with the matching entry in `checksums-sha256.txt`. The values must match exactly.

## 8. Developer installation

For development from the Git repository, see the Development section in [README.md](./README.md). Developers may use Composer, Node.js, Artisan, and Git. These tools are not part of the normal browser-based installation workflow for end users.
