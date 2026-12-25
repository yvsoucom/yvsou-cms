SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

# Plugin package installation and lifecycle

## Trust boundary

Plugins are independent applications and do not execute inside the Core PHP
runtime. Core's PHP lifecycle layer owns local plugin process orchestration
through a platform-specific process backend. It is not a separate Go
Supervisor or independently deployed daemon.

Package upload, static inspection, installation, and activation are distinct
operations. ZIP scanning alone never installs or activates a plugin. A
package must pass validation before a separately authorized installation
operation can make it available to the lifecycle manager.

## Optional ZIP scan

An administrator may upload a ZIP for static inspection. Core:
- enforces archive byte, entry-count, per-file, and expanded-size limits;
- rejects unsafe paths and packages without a valid root `plugin.json`;
- calculates the archive SHA-256 digest;
- checks a limited set of PHP source patterns and reports review findings.

The scanner reads archive entries without extracting files to disk. It never
executes source code. Findings are heuristic and may produce false positives
or miss malicious behavior. This is not a malware verdict or a substitute
for sandboxed execution, dependency auditing, and manual review.

## Local process lifecycle

For locally managed plugins, Core persists installation/configuration inputs
outside the runtime registry and asks the configured process backend to
start or stop the plugin application. The Supervisor keeps the authoritative
active-instance registry in memory. It must not create a duplicate Core
database registry of runtime instances or credentials.

After a Core restart, the Supervisor asks the backend to rediscover managed
processes, verifies process identity, rebuilds its runtime registry, and
requires each surviving plugin to complete fresh registration. After an
individual plugin restart, only that instance re-registers.

The process backend must use bounded arguments, explicit working directories,
a minimal environment, timeouts, and verified process identity. Never build
shell commands by concatenating plugin-controlled strings. Do not expose
process handles or secrets in logs or admin responses.

## Remote deployment

A plugin may instead run on another host or deployment platform. Core can
call its configured HTTPS REST endpoints, but does not claim to manage that
remote process lifecycle. Local process supervision and remote endpoint
integration are separate deployment modes.

## Activation gate

Do not enable installation-to-activation transitions until process backend
safety, recovery, registration, scoped API authorization, and lifecycle
revocation have automated coverage.
