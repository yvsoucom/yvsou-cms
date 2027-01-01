SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-FileContributor: Lican Huang
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

# YVSOU-CMS

**YVSOU-CMS** is a Laravel-based content management system developed by Hangzhou Domain Zones Technology Co., Ltd. It provides fine-grained permission control, a dynamic hierarchical directory system, extensible plugins and themes, shortcodes, filters, REST APIs, and optional WebSocket services.

The CMS is designed for extensibility and commercial readiness. It is a redevelopment of core capabilities from the DSCloud platform, originally launched in 2011.

## Features

- Dynamic and hierarchical directory system
- Group and file-based access control (GFAC)
- Laravel-based application architecture
- Optional plugins and dynamically switchable themes
- Shortcodes and filters
- REST API with scoped bearer-token permissions
- MySQL, PostgreSQL, and SQLite database support
- Browser-based first-time installation
- Database schema management through Laravel migrations
- WebSocket support using Workerman or Swoole

## Requirements

- PHP 8.2 or later, with the extensions required by Laravel and the selected database driver
- A supported database: MySQL, PostgreSQL, or SQLite
- A web server configured to serve the application's `public/` directory
- Writable `storage/` and `bootstrap/cache/` directories

The release package is intended to include the application runtime dependencies and compiled frontend assets. A production server should not need Node.js or Composer for the normal browser-based installation.

## Installation and updates

Install YVSOU-CMS from the packaged source release and complete the browser-based setup at `https://your-domain.example/install`.

The installer collects the application and database connection settings. The target database must already exist and the configured database user must have permission to create and alter tables. **Laravel migrations create and evolve the CMS tables; users do not import SQL dump files or run install.sql scripts.**

For updates, use a compatible packaged source release and the supported updater when available. Back up the database and application configuration before replacing application files or applying migrations. Never overwrite the existing `.env`, user uploads, or locally installed extensions during an update.

See [INSTALL.MD](./INSTALL.MD) for the installation and update guide. The administrator-facing updater now verifies release checksums, creates retained database and application-file backups, enables maintenance mode, applies Laravel migrations, and attempts rollback if deployment fails. It remains an alpha feature: test it on a staging copy first. MySQL and PostgreSQL automatic rollback require their native dump/restore command-line tools.

## Key files

| File | Purpose |
|---|---|
| `composer.json` / `composer.lock` | PHP dependency definitions |
| `env.example` | Example environment configuration |
| `config/version.php` | CMS version metadata |
| `routes/web.php` | Web routes |
| `routes/api_v1.php` | Versioned REST API routes |
| `database/migrations/` | Database schema history |

## Development

For contributors working from Git:

```bash
git clone https://github.com/yvsoucom/yvsou-cms.git
cd yvsou-cms
cp env.example .env
composer install
php artisan key:generate
```

Configure the database connection in `.env`. Create the target database first (for example, through the database server's administration tool), then run:

```bash
php artisan migrate
npm install
npm run build
```

For local development, start the Laravel server and Vite development server using the scripts appropriate to your environment. Do not use legacy `install.sql` or `install57.sql` instructions; schema changes belong in versioned Laravel migrations.

## Vue 3 administration frontend

YVSOU-CMS includes a first-class Vue 3 + TypeScript administration frontend. It is the complete administration client for **Headless** deployments and a fully independent alternative to Blade/Alpine in **Both** deployments. It is not a demo-only feature.

The Vue application communicates with the Laravel backend through the versioned Core API (`/api/v1`) only. It must not access Laravel models, database tables, PHP services, or Blade administration routes directly. Laravel remains authoritative for authentication, authorization, validation, business rules, and persistence. Both frontends use the same backend services and data.

The Vue source is currently in [frontend-demo/](./frontend-demo/) while the repository-wide path migration is audited. The directory's original code and documentation are independently licensed under MIT; this does not change the GPLv3-or-commercial licensing of the Laravel CMS core, other repository components, or third-party dependencies.

The release workflow publishes three artifacts: the Core installer without `vendor/`, the Core installer with `vendor/`, and a Vue frontend-only static package. Both Core installers include the compiled Vue app at `public/admin-vue/`; the separate Vue-only archive contains no Laravel Core or PHP and can be hosted independently by setting its public `config.js` to the existing Core API v1 URL. Production servers do not need Node.js.

To develop it locally:

```bash
cd frontend-demo
npm install
npm run dev
```

See [frontend-demo/README.md](./frontend-demo/README.md), [frontend-demo/FRONTEND_AUDIT.md](./frontend-demo/FRONTEND_AUDIT.md), and [INSTALL.MD](./INSTALL.MD) for implementation status, API boundaries, and installation details.

## Plugins and themes

Plugins and third-party themes are optional extensions and are installed separately by the site administrator. They are not bundled as Git submodules in the core CMS release. The core application must remain usable when optional extensions are not installed.

- [MoneyPlugin](https://github.com/yvsoucom/MoneyPlugin)
- [PurityTheme](https://github.com/yvsoucom/PurityTheme)

Plugin registration records are stored in the Core filesystem under `storage/app/private/plugin-registrations`; signed-request replay protection uses a separate file ledger under `storage/app/private/plugin-nonces`; short-lived plugin API bearer credentials and one-time user delegation tokens use `storage/app/private/plugin-credentials`. All three use exclusive filesystem locks and atomic replacement. Configure alternate locations with `PLUGIN_REGISTRATION_PATH`, `PLUGIN_NONCE_PATH`, and `PLUGIN_CREDENTIAL_PATH`. Plugin identity, replay protection, and plugin bearer credentials do not use a database or Laravel's cache driver. Core creates the directories with mode `0700` and registry, ledger, and lock files with mode `0600`; it fails closed if required permission changes, storage reads, or atomic writes fail, and rejects symbolic links at the protected storage paths. Run Core workers as a dedicated OS account, ensure no untrusted process can write to these directories or their parent directories, and keep them outside the public web root. Back up all three directories together using encrypted, access-restricted backups; test restoration because losing the nonce ledger can permit replay of still-valid signed requests. Keep all three directories on durable local storage shared by all workers on one Core host. Multi-host Core deployments are not supported for plugin authentication unless the shared filesystem's cross-host `flock` and atomic-replacement semantics have been independently verified; do not assume a network filesystem provides them.

## License

YVSOU-CMS core is dual-licensed under:

- [GPL-3.0-or-later](./LICENSE)
- [Commercial License](./COMMERCIAL-LICENSE.md)

See the [Contributing Guide](./CONTRIBUTING.md) for contribution terms.

## Project links

- [Installation guide](./INSTALL.MD)
- [Issues](https://github.com/yvsoucom/yvsou-cms/issues)
- [Live metrics](https://yvsoucom.github.io/metrics-dashboard/)
- [Demo site](https://cms.yvsou.com/)
- [Test site](https://cms-test.yvsou.com/)

## WebSocket service

WebSocket support is disabled by default and requires scoped API bearer tokens. Configure the service in `.env`:

```dotenv
WEBSOCKET_ENABLED=true
WEBSOCKET_DRIVER=workerman
WEBSOCKET_HOST=127.0.0.1
WEBSOCKET_PORT=8080

# Swoole configuration, when using the Swoole driver:
SWOOLE_HOST=127.0.0.1
SWOOLE_PORT=9502
```

The WebSocket listener binds to loopback. Put a TLS-terminating reverse proxy in front of it; do not expose the listener directly to the public internet.

Start Workerman with:

```bash
php artisan ws:start
php artisan ws:control status
php artisan ws:control stop
```

Swoole lifecycle management should be handled by a process supervisor and requires the PHP Swoole extension. The current implementation uses a single worker because its connection registry is in memory; multi-worker deployment requires a shared message broker.

## References

- [Authorization Policies and Co-Operating Strategies of DSCloud Platform](https://arxiv.org/pdf/1801.02147)
- [Directory Service Provided by DSCloud Platform](https://arxiv.org/pdf/1710.08101)
