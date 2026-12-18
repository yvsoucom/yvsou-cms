<!--
SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-FileContributor: Lican Huang
SPDX-License-Identifier: MIT
-->

# YVSOU-CMS Vue 3 frontend demo

**License: MIT.** This directory is an independently licensed component of the YVSOU-CMS repository. The MIT license applies only to the original code and documentation in `frontend-demo/`; it does not relicense the Laravel CMS core, other repository files, or third-party dependencies. See [LICENSE](./LICENSE) for the complete MIT terms and the repository root for the CMS core licensing terms.

This is an independently runnable Vue 3 frontend for YVSOU-CMS. It does not replace or alter the current Laravel Blade/Alpine frontend. It can run in mock-data mode or connect to an existing Laravel API v1 deployment.

## Stack

- Vue 3
- TypeScript
- Vite

## Run locally

From the repository root:

```bash
cd frontend-demo
npm install
npm run dev
```

To use mock data, open the local URL printed by Vite. To connect to a Laravel server, copy `.env.example` to `.env`, set `VITE_API_BASE_URL` to the server's `/api/v1` URL, then restart Vite.

## Build

```bash
npm run build
npm run preview
```

The production demo bundle is written to `frontend-demo/dist/`.

## Current prototype screens

- Overview dashboard with sample metrics and recent content
- Search-first domain explorer (localized/original title and numeric ID), root-directory tree browsing, domain details, creator-owned trash, restore, and permanent-delete controls
- Selected-domain actions for creating child domains and posting content, with permissions loaded from the core API
- Content listing, search, API-backed post creation and editing
- Booking listing, file requests, provider uploads and participant downloads
- Illustrative users and rights model
- Basic workspace settings
- Public website preview
- Anonymous public browsing and server-backed published-content search
- Responsive visitor state with a sign-in path to authenticated workspace features

Without `VITE_API_BASE_URL`, the demo uses local mock data. When configured, the demo loads published posts and publicly visible domains from `GET /posts` and `GET /domains`. The sign-in dialog uses `POST /auth/login`; the one primary bearer token is stored in browser local storage and used for all authenticated API requests. The demo calls `GET /auth/me` for identity and `GET /auth/permissions` for the scopes actually attached to the current token. When a domain is selected, it calls `GET /auth/permissions?domain_id={full-numeric-domain-path}` to retrieve effective domain rights. These rights and scopes drive frontend visibility only; Laravel remains authoritative for every protected operation. No secondary write token is created and no token is issued per domain. On login, the demo best-effort revokes active legacy tokens named `Vue frontend demo` that were created by older versions. Administrator accounts can also load the user list through `GET /users`. Domain navigation requests localized dictionary titles using the browser's preferred language (with an English/Chinese override). The API returns both the display title and canonical original title/language while preserving the numeric domain path identity.

Anonymous visitors can browse publicly visible domains and published posts without a bearer token. Public search uses `GET /search?q={term}` and remains server-filtered to published content. If a stored bearer token has expired, public reads retry once without credentials and clear the stale local token, so an expired session does not block public browsing. After sign-in, the primary bearer token is sent so the core can return additional private content and domains visible to that user. The demo can create and update posts through `POST /posts` and `PATCH /posts/{id}`, and create child domains through `POST /domains`. It connects domain trash, restore, and permanent deletion to the lifecycle endpoints: `DELETE /domains/{id}`, `GET /domains/trash`, `POST /domains/{id}/restore`, and `DELETE /domains/{id}/permanent`. Active-domain lifecycle controls are shown only when the core reports `manage_domain`; child creation requires the separate `add_child` capability, and directory write permission is not treated as domain-management permission. The Vue client does not infer these capabilities from an administrator role. Trashed-domain lifecycle controls are conservatively limited to the recorded creator because the trash listing does not return a per-domain capability snapshot. Navigation also checks the matching API scope (including `users.read` for the administrator-only user list) before exposing or loading protected screens. Trashing and restoring affect only the selected domain; permanent deletion is blocked unless every descendant is already trashed. Without an API configuration, content creation remains a local mock action. Domain membership is connected to `GET/POST/DELETE /domains/{id}/membership`; domain owners and administrators can list members and pending requests, approve requests, and remove members through the existing membership endpoints. Direct user and group permission grants are connected to the existing `/domains/{id}/grants` endpoints. The UI displays these administration controls only when the core-reported effective domain permissions and the corresponding API token scopes allow them. Directory writers do not receive member- or grant-administration controls. Domain metadata editing, live dashboard aggregates and full public-site rendering are not yet connected. The anonymous visitor landing state is a frontend entry point; all visibility filtering remains enforced by the Laravel API.

## Integration boundary

The prototype is isolated from the root Vite configuration and root npm dependencies. It reuses the existing Laravel API v1 contract; it does not create a competing backend API. The existing Blade/Alpine application remains the production interface unless a separate migration is explicitly planned and tested.
