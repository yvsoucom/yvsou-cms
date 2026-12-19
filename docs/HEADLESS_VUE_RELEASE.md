<!--
SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-FileContributor: Lican Huang
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
-->

# Headless Vue frontend and release requirements

## Product decision

The Vue 3 + TypeScript application is a first-class YVSOU-CMS administration frontend. It is not a demo, optional showcase, or partial companion to Blade.

- **Web mode:** Blade/Alpine is the complete administration frontend. The versioned REST API is disabled.
- **Headless mode:** Vue is the complete administration frontend. The public versioned Core API is enabled. Blade public/admin routes are not required and are disabled by deployment-mode middleware.
- **Both mode:** Blade and Vue are independently complete administration frontends over the same Laravel backend, services, authorization rules, and database.

A Headless installation must be operable without using Blade/Alpine for administration. A public website can be rendered by a separately deployed client, by Vue, or by an explicitly enabled web frontend according to the deployment architecture.

## Mandatory Vue/Core API boundary

The Vue application may communicate with the CMS only through documented, versioned Core APIs (currently `/api/v1`). It must not:

- query or mutate database tables directly;
- call Laravel models, PHP services, controllers, or internal routes;
- rely on Blade-rendered HTML, Alpine state, or session-only admin pages;
- reproduce backend authorization or business rules as a source of authority.

The frontend may request permission snapshots and use them to hide or disable unavailable controls. These snapshots are only UI guidance. Every protected operation must still be authorized and validated by Laravel on the server.

Any new administrative feature must be implemented in this order:

1. Define the versioned Core API contract and permission scopes.
2. Implement or reuse the backend service/controller and enforce authorization server-side.
3. Add API feature and authorization tests, including hidden-resource/IDOR cases where relevant.
4. Document the endpoint and response in the OpenAPI specification.
5. Implement the Vue API client and user interface using only that contract.
6. Add API-client unit tests and browser workflow tests.
7. Verify the same operation through Blade in Both mode when the feature is shared.

## Required administration coverage

Headless Vue must provide all functions needed to operate a CMS installation, subject to the current user's permissions:

- authentication, logout, profile, session/token lifecycle;
- dashboard and operational status;
- domain hierarchy, search, trash, restore, permanent deletion;
- effective domain permissions, memberships, membership requests, and grants;
- content creation, editing, publishing, association, deletion, and restoration;
- media/file upload, listing, download, and deletion;
- comments and moderation;
- booking requests, provider workflows, uploads/downloads, cancellation and rejection;
- users, roles, and rights administration;
- messages, notifications, and read state;
- system settings, mail settings, localized public-page settings, API tokens, and usage/audit records;
- localization, navigation, accessible dialogs, responsive layouts, loading/error/empty states;
- public-site functions that are in the selected product scope.

A visible control is not complete until it performs a real Core API operation, reports failures, and has appropriate tests. Mock fixtures are permitted only in explicit development/test mode and must never be mistaken for production persistence.

## Installation and bootstrap

The current installer already asks for `web`, `headless`, or `both`, persists `CMS_DEPLOYMENT_MODE`, runs migrations, creates the initial administrator, and writes the installation lock. The installer and health endpoint remain available during setup.

The Laravel installer is the only CMS installer. Vue is a static browser application, not a second installer: it does not configure `.env`, create databases, run migrations, or create the first administrator. When Vue is hosted separately from Core, its public runtime `config.js` identifies the existing Core API v1 URL. The Core API remains responsible for authentication and all privileged operations. No Vue bootstrap API or separate Vue installer wizard is required.

## Release package requirements

The release publishes three ZIP artifacts:

1. Core installer without `vendor/`; Composer dependencies are installed on the target server.
2. Core installer with `vendor/`; for servers where Composer is unavailable. Both Core packages include the compiled Vue application at `public/admin-vue/`.
3. Vue frontend-only package; contains only compiled static files, public runtime `config.js`, and deployment instructions. It contains no Laravel Core, PHP, Composer dependencies, migrations, or installer.

The release build compiles Vue once and reuses the output for all three packages. The Vue runtime config defaults to same-origin `/api/v1`; for a separately hosted Core API, edit `config.js` to set the full API v1 URL. Cross-origin deployments require an exact CORS allowlist and HTTPS.

Release verification must check that both Core ZIPs contain a non-empty `public/admin-vue/index.html` and its assets, and that the Vue-only ZIP contains `index.html`, `config.js`, and assets but no Core files. 

Installation smoke tests must cover all three deployment modes and confirm:

- Web: Blade routes work; API routes are disabled.
- Headless: API and `/admin-vue/` work; Blade administration routes are disabled.
- Both: both administration clients and the API work.
- The installer and health endpoint remain available during initial setup in every mode.

The release workflow builds `frontend-demo/` into `public/admin-vue/`, includes that output in both Core packages, and creates a separate static Vue-only archive. The folder name is legacy and must be renamed only after all workflow, documentation, test, Vite, and installer references have been migrated together.

## Current status and next work

The deployment-mode setting and middleware, Vue production build, package inclusion, API client, and frontend CI workflow already exist. This is not yet evidence that every administrative function is complete.

Next work is to:

1. complete a Core API coverage matrix against every Blade administration capability;
2. finish missing backend Core API endpoints and OpenAPI contracts before adding dependent Vue controls;
3. complete each Vue module and remove production placeholder/mock behavior;
4. complete the Vue frontend modules and runtime deployment configuration;
5. add release-archive content checks and end-to-end installation tests for Web, Headless, and Both;
6. migrate `frontend-demo/` to the production path `frontend/` after reference audit;
7. publish a release only after all Headless acceptance tests pass.
