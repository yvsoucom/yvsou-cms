SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-FileContributor: Lican Huang
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

# Platform-independent plugin process management

## Architecture

Core remains a PHP application and does not load plugin code. Plugins are
independent applications, potentially written in PHP, Java, Python, Node.js or
another supported runtime. Core communicates with plugin HTTP APIs using
REST, mTLS and a separately validated user-delegation context.

Process management is behind the PHP `PluginProcessBackend` interface. The
backend controls host-provisioned service definitions; it does not define
package commands or trust plugin manifests as operating-system policy.

The intended platform mapping is:

- Linux: systemd service backend.
- macOS: launchd service backend.
- Windows: Windows Service backend.

The first implementation increment provides a Linux systemd **user-unit**
backend. It does not require Core to be root and can control only the fixed
`yvsou-plugin@<instance-id>.service` unit namespace. Unit definitions must
already have been provisioned by the host administrator. The backend does not
install, modify, or remove unit files.

## Privilege and isolation boundaries

The systemd user backend runs with the Core hosting account's user manager.
This is useful for non-root/VPS hosting, but all managed processes share that
OS account's identity. It is not equivalent to separate per-plugin users,
system-level systemd sandboxing, or a privileged host runtime.

For stronger production isolation, a separately deployed host-side broker
must own system-level service provisioning and expose only a narrow,
authenticated lifecycle API. The Core web process must never receive root
privileges, unrestricted sudo, arbitrary command execution, or arbitrary
systemd unit control.

On shared hosting where persistent processes or user systemd are unavailable,
plugins must run on a separate plugin host and Core must communicate with them
over REST + mTLS. The plugin API and identity model remains the same.

## Backend contract

The PHP backend contract exposes only start, stop, restart and status for an
immutable instance ID. Backends must:

- validate instance IDs before constructing service identifiers;
- use fixed executable paths and argument arrays, never shell command strings;
- control only host-created service definitions;
- bound command duration and output;
- fail closed on unavailable permissions or malformed status;
- never report a process as healthy based only on OS process state.

OS process status is operational metadata, not plugin trust or readiness.
Only authenticated bidirectional mTLS checks, exact instance identity binding,
user-delegation audience validation and fresh health checks can make an
instance eligible for routing.

## Migration from the Go Supervisor

The existing Go service contains security primitives for mTLS issuer storage,
rotation and revocation. These are not process-management conveniences and
must not be discarded. They must be replaced by reviewed PHP/host-side
implementations and equivalent tests before the Go source and build pipeline
are deleted.

During migration, the Go Supervisor's lifecycle mutations remain disabled.
The PHP process backend introduced here is a platform boundary foundation;
it is not connected to package provisioning, credential delivery, runtime
reconciliation, Core routing or plugin activation.

EduPlugin and MoneyPlugin remain inactive until all existing security gates
are implemented and verified.
