<!--
SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-FileContributor: Lican Huang
SPDX-License-Identifier: MIT
-->

# Vue frontend-only package deployment

This package contains only the compiled YVSOU-CMS Vue administration frontend. It does not contain Laravel Core, PHP code, Composer dependencies, database migrations, or an installer. Deploy it to any static web host.

## Configure the Core API URL

Edit `config.js` before serving the package:

```js
window.YVSOU_CMS_CONFIG = {
  apiBaseUrl: 'https://api.example.com/api/v1',
};
```

For a same-origin deployment, use `'/api/v1'`. The URL must point to the versioned Laravel Core API base path, not merely the domain root.

The configuration file is public. Never place passwords, bearer tokens, API keys, or other secrets in it.

## Cross-origin deployments

When the frontend and Core API use different origins, configure the Laravel server to allow the exact frontend origin through CORS. Use HTTPS for both sites in production. The Core API remains responsible for authentication, authorization, validation, business rules, and persistence.

## Static hosting

Upload the contents of the package directory to the desired web root. The application uses hash-based client routing, so no server-side route rewrite is required. Keep `config.js` alongside `index.html` and the `assets/` directory.

## Compatibility

Use a Vue frontend package built for the same YVSOU-CMS release/API version as the Core server. The frontend cannot operate as a standalone CMS without a compatible Laravel Core API.
