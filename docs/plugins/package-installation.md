SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

# Optional plugin source inspection

## Trust boundary

Core does not install, extract, stage for deployment, or execute plugin
packages. Plugin releases are deployed by each plugin's own hosting
environment using its own pipeline, container platform, process manager, or
static hosting provider. Plugin artifacts and runtime secrets do not enter
Core's executable application tree.

## Optional ZIP scan

An administrator may upload a ZIP for static inspection. Core:
- enforces archive byte, entry-count, per-file, and expanded-size limits;
- rejects unsafe paths and packages without a valid root `plugin.json`;
- calculates the archive SHA-256 digest;
- checks a limited set of PHP source patterns and reports review findings.

The scanner reads archive entries without extracting files to disk. It never
installs, activates, or executes source code. Findings are heuristic and may
produce false positives or miss malicious behavior. This is not a malware
verdict or a substitute for sandboxed execution, dependency auditing, and
manual review. The uploaded temporary file is not retained as a deployment
artifact.

## Independent deployment

A plugin owns its runtime, dependencies, configuration, database, secrets,
frontend, REST API, health endpoint, logs, scaling, backups, updates, and
recovery. It may run on the same physical server as Core or on a remote server.

## Core integration

Core uses static deployment configuration to map plugin slugs to HTTPS REST
endpoints. It supports bounded health checks and fixed remote shortcode and
filter operations. It does not maintain a database instance registry,
instance IDs, per-instance credentials, or plugin process lifecycle state.
