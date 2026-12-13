SPDX-FileCopyrightText: 2025 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-FileContributor: Lican Huang
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 
## About yvsou-cms
  
 
**yvsou-cms** is a powerful content management system developed with Laravel by Hangzhou Domain Zones Technology Co., Ltd.  It features fine-grained permission control, dynamic directory structures, and is designed for extensibility and commercial readiness. yvsou-cms also features dynamic themes and plugins frameworks and shortcodes and filters similar with wordpress. yvsou-cms is a newly redeveloped content management system built with Laravel, encompassing the core functionalities of the DSCloud Platform, which was originally launched in 2011 by Hangzhou Domain Zones Technology Co., Ltd.



---
→ ## ⭐ Star This Repository  
→ **If you use yvsou-cms in your projects, star it to show support and help others discover it!**  
→ *Why star?* Stars improve GitHub visibility and prioritize bug fixes for active users.  

[![GitHub Stars](https://img.shields.io/github/stars/yvsoucom/yvsou-cms?style=social)](https://github.com/yvsoucom/yvsou-cms/stargazers)  
→ *Embedded star counter for social proof*  

## 🚀 Features

- Dynamic and hierarchical directory system  
- Group and File-based access control (GFAC)  
- Clean Laravel architecture  
- Optional commercial-grade add-ons  
- Dynamic themes upload and switch
- Dynamic plugins upload and activation
- Shortcodes and filters similar with wordpress
- Multi database engines supported, such as Mysql , PostgreSQL and SQLite
- Easy install guide similar with wordpress
- Easy upgrade similar with wordpress
- websocket support("workerman" or "swoole")


---

## 📄 Key Files

| File                  | Description                                 |
|-----------------------|---------------------------------------------|
| `composer.json`       | Laravel dependencies and package config     |
| `env.example`         | Sample environment configuration file       |
| `yvsou_example_config`| Sample custom  configuration file           |
| `routes/web.php`      | Web routes for frontend/backend             |




## 🛡️ License Options

yvsou-cms uses **dual licensing** to support both open-source and commercial use:

 ## Legal and Contribution Info

- 📜 [License (GPL-3.0-or-later)](./LICENSE) — Open-source terms under GPL-3.0-or-later  
- 💼 [Commercial License](./COMMERCIAL-LICENSE.md) — Terms for commercial usage and premium features  
- 🤝 [Contributing Guide](./CONTRIBUTING.md) — How to contribute and contributor rights  


 Dual License Rights Overview: GPL-3.0-or-later vs Commercial
+---------------------+-------------------------+-----------------------------+
|                     | 👩‍💻 Contributor (GPLv3)  | 💼 Commercial User           |
+---------------------+-------------------------+-----------------------------+
| Use Freely          | ✅ Yes                  | ✅ Yes                      |
| Modify              | ✅ Yes                  | ✅ Yes                      |
| Share/Redistribute  | ✅ Yes (GPL required)   | ✅ Yes (no GPL required)    |
| Attribution         | ✅ Required             | ❌ Not required             |
| Private Use Only    | ✅ Yes                  | ✅ Yes                      |
| Legal Support       | ❌ No                   | ✅ Yes                      |
| Pay License Fee     | ❌ No                   | ✅ Yes (if not GPL)         |
+---------------------+-------------------------+-----------------------------+

## Dev guide

# Clone your repository from GitHub
git clone https://github.com/yvsoucom/yvsou-cms.git

# Go into the project directory
cd yvsou-cms
cp env.example .env
php artisan key:generate
cp yvsou_example_config.php config/yvsou_config.php
run mysql install.sql or install57.sql
edit .env for db setting

# Install PHP dependencies
composer install

# Install Node.js dependencies
npm install

# run yvsou-cms app
npm run dev


## Installation
  [INSTALL.MD](./INSTALL.MD) — Guide for installation 

[Working? Let us know ](https://github.com/yvsoucom/yvsou-cms/issues)

## 🛠️ Contribute
1. [Check out Good First Issues](https://github.com/yvsoucom/yvsou-cms/issues?q=is:open+is:issue+label:%22good+first+issue%22)

2. [Contribution Guidelines](./CONTRIBUTING.md)

3. Submit a PR!

→ New contributors welcome! 🙌

## Plugins
  MoneyPlugin , plugin supports several pay methods and accounting transactions  
  [https://github.com/yvsoucom/MoneyPlugin] https://github.com/yvsoucom/MoneyPlugin

## Themes
  PurityTheme , simple theme demostrates dunamic theme support.
  [https://github.com/yvsoucom/PurityTheme] https://github.com/yvsoucom/PurityTheme
 
## Live Metrics  

You can access the live Metrics here:

[https://yvsoucom.github.io/metrics-dashboard/](https://yvsoucom.github.io/metrics-dashboard/)

## Demo migration site  from dscloud platform

[https://cms.yvsou.com/]  migration from dscloud platform  (https://cms.yvsou.com/)     

## Demo test web site

[https://cms-test.yvsou.com/]   test yvsou-cms site  (https://cms-test.yvsou.com/)



# WebSocket Server (Workerman / Swoole)

yvsou-cms supports Workerman and Swoole WebSocket servers. The service is disabled by default and requires scoped API bearer tokens.

## Configuration

Set these values in `.env`:

```dotenv
WEBSOCKET_ENABLED=true
WEBSOCKET_DRIVER=workerman
WEBSOCKET_HOST=127.0.0.1
WEBSOCKET_PORT=8080

# For Swoole:
SWOOLE_HOST=127.0.0.1
SWOOLE_PORT=9502
```

The WebSocket process deliberately binds only to a loopback IP address. Put a TLS-terminating reverse proxy (for example, Nginx) in front of it; do not expose the WebSocket listener directly to the public internet.

## Start and manage

Start the configured server:

```bash
php artisan ws:start
```

For Workerman, the `ws:control` command also supports `start`, `stop`, and `status`:

```bash
php artisan ws:control status
php artisan ws:control stop
```

Swoole lifecycle management should be handled by the process supervisor. Swoole requires the PHP Swoole extension.

## Authentication and message permissions

Clients must provide an API bearer token during the WebSocket handshake. The token must include `messages.read` to receive direct messages and `messages.write` to send them. Tokens without the required scopes are rejected.

The current implementation uses one worker so its in-memory connection registry remains consistent. Multi-worker scaling requires a shared message broker.

## Publish Paper References
[Lican Huang, Authorization Policies and Co-Operating Strategies of DSCloud Platform
](https://arxiv.org/pdf/1801.02147)
[Lican Huang, Directory Service Provided by DSCloud Platform
](https://arxiv.org/pdf/1710.08101)