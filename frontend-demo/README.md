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
- Domain tree and domain detail panel
- Content listing, search and local draft creation
- Booking listing and local status toggle
- Illustrative users and rights model
- Basic workspace settings
- Public website preview

Without `VITE_API_BASE_URL`, the demo uses local mock data. When configured, the demo loads published posts and publicly visible domains from `GET /posts` and `GET /domains`. The sign-in dialog uses `POST /auth/login`; the bearer token is stored in browser local storage and used for `GET /auth/me`. Administrator accounts can also load the user list through `GET /users`. Public post/domain reads deliberately omit the login token because the login-issued token does not include `posts.read` or `domains.read` scopes. The demo can create and update posts through `POST /posts` and `PATCH /posts/{id}`, and create child domains through `POST /domains`. On sign-in it uses the primary login token only to mint a separate 30-day token scoped to `posts.write` and `domains.write`; the primary token is not broadened. Server-side CMS ownership and domain-right checks remain authoritative. Without an API configuration, content creation remains a local mock action. Domain editing, trash/restore, grants, membership administration, bookings, dashboard aggregates, and public-site rendering are not yet connected.

## Integration direction

The prototype is intentionally isolated from the root Vite configuration and root npm dependencies. Once the UI and information architecture are approved, we can define typed API clients and connect selected screens to the existing Laravel routes. The existing Blade/Alpine application remains the production interface until that migration is explicitly planned and tested.
