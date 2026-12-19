<!--
SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-FileContributor: Lican Huang
SPDX-License-Identifier: MIT
-->

# YVSOU-CMS Vue frontend

**License: MIT.** This directory is an independently licensed frontend component. The MIT license applies only to the original code and documentation in this directory; it does not relicense the Laravel CMS core, other repository files, or third-party dependencies. See [LICENSE](./LICENSE) and the repository root for their respective terms.

This Vue 3 + TypeScript application is a first-class frontend for YVSOU-CMS. It is being developed as a complete, production-capable administration client for Headless mode and as a full alternative administration client in Both mode. It is not a demonstration-only product. The current implementation is incomplete; see [FRONTEND_AUDIT.md](./FRONTEND_AUDIT.md) for the module-by-module implementation requirements and verification status.

## Operating modes

- **Web:** Laravel Blade/Alpine provides the administration interface.
- **Headless:** this Vue application provides the complete administration interface through Laravel API v1; administration must not depend on Blade/Alpine.
- **Both:** Vue and Blade/Alpine provide complete administration interfaces over the same Laravel services, authorization rules, and database.

The public website may be served by Laravel/Blade, this Vue application, or an independently developed client according to the deployment scope. Laravel remains the authority for authentication, authorization, validation, business rules, and persistence. Vue permission data is used only to guide interface visibility; protected API requests are always authorized by Laravel.

## Stack

- Vue 3
- TypeScript
- Vite
- Playwright for browser-level tests

## Run locally

From the repository root:

```bash
cd frontend-demo
npm install
npm run dev
```

For local development, copy `.env.example` to `.env` and set `VITE_API_BASE_URL` to the server's `/api/v1` URL. For a packaged static deployment, edit the public `config.js` next to `index.html`; set `apiBaseUrl` to `/api/v1` for same-origin hosting or to the full remote API v1 URL for a separate Core server. Runtime `config.js` takes precedence over the build-time environment value. For a UI-only local preview, explicitly set `VITE_API_BASE_URL=` and `VITE_ENABLE_DEMO_FIXTURES=true`. Fixtures are disabled by default and are never a substitute for production persistence or backend authorization. The release build writes the compiled application to Laravel's `public/admin-vue/` directory.

## Build and test

```bash
npm run build
npm run test:e2e
```

Or run both checks:

```bash
npm test
```

The production bundle is written to `dist/`. Playwright browser tests use a mocked Laravel API and verify selected frontend workflows and permission-aware presentation. They do not replace Laravel integration/authorization tests or tests against a real installed CMS.

## Current implementation status

The application currently contains partial screens and API integration for authentication, overview, domains and domain lifecycle, content, bookings, users/rights, settings, and a public website preview. Domain lifecycle browser tests already exist. Several modules, workflows, and backend API integrations remain incomplete; a visible control must not claim success unless it performs a real operation.

The API client uses the Laravel API v1 contract. It reads token scopes and effective domain permissions from Laravel; it does not infer domain-management rights from a user role. The backend remains authoritative for every protected operation.

## Development principles

1. Complete every required administrative module for independent Headless operation.
2. Keep business rules and authorization in Laravel services/controllers/policies; do not duplicate them in Vue.
3. Build reusable Vue views, components, composables, and API modules rather than a monolithic application component.
4. Use real API data in connected/production mode; isolate fixtures to explicit development/test contexts.
5. Cover API behavior with unit/component tests and user workflows with browser-level tests.
6. Verify Web, Headless, and Both installation modes before release.
