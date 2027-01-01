SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

# Plugin package inspection and independent deployment

## Trust boundary

Plugins are independent applications and do not execute inside the Core PHP
runtime. Core does not own plugin processes, start or stop them, discover
them, or maintain a runtime process registry.

Local and remote plugins have exactly the same isolation boundary: both run
as separate OS processes with separate application runtimes, dependencies,
configuration, data, and API surfaces. A local plugin is not loaded into Core
or granted access to Core memory, PHP classes, database connections,
filesystem, or secrets. Location changes only where the independent process
is deployed; plugin identity and Core communication contracts remain the
same.

Plugin source packages and runtime deployment are managed independently of
Core registration. Core does not require a plugin installation slot, package
directory, source tree, or vendor dependencies in order to register or
authorize a plugin.

## Optional ZIP scan

The existing ZIP upload and static inspection capability may be used for
review. Core:
- enforces archive byte, entry-count, per-file, and expanded-size limits;
- rejects unsafe paths and packages without a valid root plugin.json;
- calculates the archive SHA-256 digest;
- checks a limited set of PHP source patterns and reports review findings.

The scanner reads archive entries without extracting files to disk. It never
executes source code, installs a package, or starts a process. Findings are
heuristic and may produce false positives or miss malicious behavior. This
is not a malware verdict or a substitute for sandboxed execution, dependency
auditing, and manual review.

## Independent deployment

Plugin owners deploy and operate their own local or remote plugin
applications. They are responsible for process start, stop, restart,
monitoring, recovery, runtime dependencies, and endpoint availability.

Core's role begins with registration and authorization. An administrator
approves a plugin identity and grants explicit scopes. Core communicates with
the independently deployed plugin through configured authenticated HTTPS
endpoints and enforces authorization on plugin-to-Core requests.

No local process backend, remote deployment agent, lifecycle manager, or
process-generation attestation is required by Core. A plugin's IP address or
health endpoint is not proof of identity.

## Activation gate

Keep plugin activation disabled until registration approval is connected to
the inbound API authorization guard, signed requests and nonce replay
protection are complete, disable/revocation take effect immediately, and
adversarial end-to-end authorization tests pass.
