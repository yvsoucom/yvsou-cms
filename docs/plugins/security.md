<!-- SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd. -->
<!-- SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary -->

# Plugin security policy

## Core data access

Plugins must use the public Core service contracts for all Core-owned data and operations. They must not query Core tables, instantiate Core Eloquent models, run SQL, or alter Core schemas directly.

The initial static audit rejects:
- Laravel DB and Schema facade calls.
- Direct use of Core Eloquent models and inheritance from `App\\Models\\`.
- Direct PDO/MySQL/PostgreSQL/SQL Server connection helpers.
- PHP files that cannot be parsed.

Plugin code is audited before it is enabled, before an uploaded plugin's migrations run, and again before a plugin service provider or active theme functions are loaded. A failed audit blocks activation/loading. Findings are written to the application log and displayed in Plugin Manager.

## Plugin-owned storage

The initial policy is intentionally stricter than merely protecting Core tables: it blocks direct database access from plugins altogether. A future Plugin Storage API should provide namespaced, plugin-owned storage through a Core service, with table-prefix enforcement and migration ownership. Do not bypass the auditor to make plugin migrations work.

## Security boundary

This AST audit is a source-code gate, not a sandbox. PHP plugins execute in the same process and with the same operating-system/database credentials as Core. Static analysis cannot reliably detect obfuscated calls, dynamic method names, reflection, arbitrary file access, or malicious behavior in dependencies. Only install trusted, reviewed plugins. Strong isolation requires running plugins out-of-process or in a separately permissioned container with restricted filesystem and database credentials.
