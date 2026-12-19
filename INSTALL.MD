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

The normal release package should include Composer runtime dependencies (`vendor/`), the compiled Blade assets, and the compiled Vue administration application under `public/admin-vue/`. Composer and Node.js should not be required on the production server for a standard packaged installation.

## 2. Prepare the database

For MySQL or PostgreSQL, create an empty database using your hosting control panel or database administrator. Create a database user and grant it permission to connect to that database and create, alter, index, and access tables. The installer verifies the supplied connection; it does not create the database itself, so the web application does not need server-level `CREATE DATABASE` privileges.

For SQLite, select a database filename in the installer. YVSOU-CMS stores the SQLite file under `storage/sqlite/`; the installer creates the directory and database file when possible. The PHP process must be able to write to `storage/` and the SQLite file.

You do **not** need to create CMS tables manually. You do **not** need to import `install.sql`, `install57.sql`, or any other SQL dump. Laravel migrations create and update the CMS schema.

## 3. Upload the release package

1. Download the YVSOU-CMS release package and its checksum file from the project's GitHub Releases page.
2. Verify the package checksum before extracting it.
3. Upload and extract the package on your server.
4. Configure the web server document root to the package's `public/` directory.
5. Ensure `storage/` and `bootstrap/cache/` are writable by the PHP process. The installer also needs to write the root `.env` file.

Do not expose the project root, `.env`, `vendor/`, or other application source directories directly through the web server. Only the `public/` directory should be web-accessible.

## Optional: deploy the Vue frontend separately

The release includes `yvsou-cms-<version>-vue-frontend-only.zip` for deployments where the Vue frontend and Laravel Core API are hosted separately. Extract the archive to a static web host and edit `config.js` next to `index.html`:

```js
window.YVSOU_CMS_CONFIG = {
  apiBaseUrl: 'https://api.example.com/api/v1',
};
```

For same-origin hosting, use `/api/v1`. For cross-origin hosting, allow the exact frontend origin in Laravel CORS configuration and use HTTPS for both sites. This file is public; never place credentials or tokens in it. The frontend authenticates users through the Core API. No Vue installer, PHP runtime, Composer dependencies, or database setup is needed on the static host. See `frontend-demo/DEPLOYMENT.md` for details.

## 4. Run the browser installer

Open:

```text
https://your-domain.example/install
```

The current setup wizard is a small server-rendered bootstrap interface. It is available in all deployment modes solely to configure the environment, prepare the database, create the first administrator, and finalize installation. In `headless` mode, the normal Blade CMS/public routes are disabled after and during setup as defined by the deployment-mode middleware; the Vue administration app is the post-install administration interface. The bootstrap wizard is not the Blade administration frontend.

A separate Vue installer is not required. The Vue frontend is a static browser application and does not install or configure Laravel Core. The release also provides a Vue frontend-only ZIP for deployment to a separate static web host; edit its public `config.js` to set the existing Laravel Core API v1 URL. This package does not contain PHP, `vendor/`, database migrations, or an installer.

The installer is a multi-step, browser-based workflow:

1. **Choose the site settings.** Select the site language, enter the site name and public URL, and choose a deployment mode:
   - `web`: enable the Laravel Blade/Alpine administration interface; the REST API is disabled in this mode.
   - `headless`: enable the REST API and use the packaged Vue administration frontend at `/admin-vue/`; Blade administration is disabled and not required.
   - `both`: enable both complete administration frontends—Blade/Alpine and Vue—over the same Laravel services and database.
   
   The installer and application health endpoint remain available in each mode.
2. **Configure the database.** Select MySQL, PostgreSQL, or SQLite and enter the connection details. For MySQL/PostgreSQL, use the database and account prepared in the previous section. For SQLite, enter a filename; the application places it in `storage/sqlite/`. The installer writes the selected settings to `.env`, prepares the SQLite file when selected, generates an application key if one is missing, and tests the database connection.
3. **Review the setup guide.** Continue to the migration page after the connection check succeeds.
4. **Run migrations.** The migration page starts Laravel migrations and displays their status. If a migration fails, use the retry control after correcting the underlying database or permission problem. Migrations create the required CMS tables and record applied migration versions.
5. **Create the initial administrator.** Enter the administrator name, email address, password, and password confirmation. The installer requires a password of at least 12 characters.
6. **Confirm finalization.** After administrator credentials are accepted, the installer rotates the session and displays a final confirmation page. Submit the confirmation form to finalize installation and write `storage/installed.lock`. A normal GET request to the confirmation page does not finalize installation.

The installer generates an application encryption key only when one is not already configured. Keep the existing `APP_KEY` during upgrades; changing it can invalidate encrypted data and sessions.

### Installation troubleshooting and recovery

- **Database connection fails:** verify the database name, host, port, username, password, network access, and database grants. The database itself must already exist for MySQL/PostgreSQL. For SQLite, verify that the PHP process can write to `storage/` and `storage/sqlite/`.
- **Environment settings cannot be saved:** verify that the application can write the root `.env` file and that the filesystem has enough free space. The installer uses a temporary file and atomic replacement when saving `.env`; inspect `storage/logs/` for details.
- **Migration fails:** correct the database connectivity or schema-permission problem and retry from the migration page. Do not import an SQL dump as a workaround.
- **Administrator setup was interrupted:** if the administrator account was created but finalization did not complete, return to the administrator recovery step and prove ownership with that administrator's email and password. Do not create a second administrator to bypass recovery.
- **Installation is already complete:** the `storage/installed.lock` marker blocks another installation. Do not delete it on a live site to rerun setup.

If the installer reports a database connection or migration error, review the Laravel log in `storage/logs/`. Error messages shown in the browser are intentionally limited and do not expose database passwords or raw migration output.

## 5. After installation

- Sign in with the administrator account created during setup.
- In `headless` mode, open `https://your-domain.example/admin-vue/` to administer the CMS through Vue. The packaged frontend defaults to the same-origin `/api/v1` API.
- In `both` mode, use either the Laravel administration interface or `/admin-vue/`; both operate on the same backend and data.
- In `web` mode, use the Laravel Blade/Alpine administration interface.
- Configure mail delivery and other site settings in the administration area.
- Configure HTTPS and production server settings.
- Application-plugin packages may be uploaded for inspection, but plugin activation is currently disabled until a separately deployed and verified isolated runtime is available. Do not treat an old `enabled.flag` as an active runtime.
- The `web`, `headless`, and `both` modes select frontend/API behavior only; none installs a plugin process supervisor or provides process isolation. Shared PHP hosting and ordinary PHP-FPM deployments can run Core but cannot activate application-plugin backends.
- Core-owned presentation is not a separately switchable theme. Do not install legacy theme packages as a way to change Core views.
- Remove any temporary installation access if the deployment instructions for your release require it. The installation lock should prevent a second installation.

## Application plugin runtime requirements

YVSOU-CMS Core does not execute application-plugin PHP, Laravel providers, routes, commands, views, or migrations. Saving a plugin database configuration does not launch a plugin service or verify database connectivity.

A plugin backend can become eligible only after the host administrator separately deploys and verifies the plugin runtime supervisor, per-plugin OS/container isolation, protected credential delivery, trusted Core gateway, and isolated migration runner. The Core installer does not install Docker/Podman, create OS accounts, modify systemd, or grant host-administration privileges.

SQLite plugin database files are created and owned by the isolated plugin runtime. Core only reserves the private path and stores encrypted configuration. If the host cannot provide the required process and filesystem boundary, keep the plugin disabled.

See [docs/plugins/PLUGIN_RUNTIME_DEPLOYMENT.md](./docs/plugins/PLUGIN_RUNTIME_DEPLOYMENT.md) for supported host profiles and deployment order. EduPlugin and MoneyPlugin are legacy in-process plugins and must remain disabled until migrated.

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
