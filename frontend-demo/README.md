<!--
SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-FileContributor: Lican Huang
SPDX-License-Identifier: MIT
-->

# YVSOU-CMS Vue 3 frontend demo

**License: MIT.** This directory is an independently licensed component of the YVSOU-CMS repository. The MIT license applies only to the original code and documentation in `frontend-demo/`; it does not relicense the Laravel CMS core, other repository files, or third-party dependencies. See [LICENSE](./LICENSE) for the complete MIT terms and the repository root for the CMS core licensing terms.

This is an isolated frontend prototype for YVSOU-CMS. It does not replace or alter the current Laravel Blade/Alpine frontend and does not require a running Laravel backend.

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

Open the local URL printed by Vite.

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

All records are mock data held in browser memory. Actions that would change server data display a demo notice or update only local prototype state. No Laravel API calls, authentication, persistence, or real booking operations are performed.

## Integration direction

The prototype is intentionally isolated from the root Vite configuration and root npm dependencies. Once the UI and information architecture are approved, we can define typed API clients and connect selected screens to the existing Laravel routes. The existing Blade/Alpine application remains the production interface until that migration is explicitly planned and tested.
