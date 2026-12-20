# SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
# SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

# Plugin authentication and Core API contract

## Deployment model

YVSOU uses one Core installation as the central management and trust authority. This is not a multi-Core or distributed control-plane design.

- Core owns user authentication, user permissions, plugin registration, plugin enable/disable, and Core-owned data.
- Each plugin is a separate application process and owns its own database.
- Plugins access Core-owned data only through versioned Core REST APIs. They never connect to the Core database.
- Core centrally configures plugin endpoints and provisions any plugin-specific service credential.
- A disabled plugin receives no traffic. Its data is retained when disabled or uninstalled unless an administrator separately requests deletion.

## User requests

1. The user signs in to Core with the normal Core account.
2. Core checks that the plugin is enabled and its runtime is available.
3. Core routes the request to that plugin and preserves the authenticated user context using a short-lived, plugin-scoped credential or equivalent server-side authenticated context.
4. The plugin calls Core REST APIs only when needed, using the user context supplied for that request.
5. Core validates the user, plugin, permission, and requested operation on every API call.

Do not forward a general-purpose Core administrator credential or unrestricted application secret to a plugin. A plugin request must not gain more authority than the authenticated user and the operations Core has enabled for that plugin.

## Central authorization

Core is the sole authority for authorization over Core-owned data. Plugin-provided user IDs, roles, domain IDs, or permission claims are input only; Core must verify them against its own current records.

- Core checks current user status, domain membership, permissions, and object-level authorization.
- Plugin access is limited to explicitly supported Core API operations.
- Plugins cannot write Core-owned tables directly.
- Each plugin may freely manage its own plugin-owned data, keyed by Core user/domain IDs as references.
- Background jobs use a plugin-specific service identity and do not impersonate a user.

## Runtime and secrets

The runtime supervisor is managed by the single Core installation. It does not represent another trust authority.

- Keep plugin processes isolated from the Core PHP process.
- Give each plugin only its own database credentials.
- Deliver credentials through the local supervisor/runtime secret mechanism, not browser responses, plugin source files, command-line arguments, or logs.
- Do not expose Core's application key, database password, or administrator credentials to plugins.
- Support same-host isolated processes first. Remote plugin hosting can be added later if it becomes a real deployment requirement; do not build a distributed identity protocol now.

## Fail-closed behavior

Core routes requests only to plugins that are enabled and have a verified, available runtime. Database configuration alone does not prove that a runtime is ready.

Until process isolation, controlled credential delivery, and the Core API authorization checks are implemented, plugin activation remains blocked. This is a practical deployment gate, not a requirement for a complex challenge/attestation protocol.

## Scope

Implement the simplest central model first. Do not add multi-Core federation, general-purpose challenge orchestration, per-request cryptographic attestation, or remote mTLS infrastructure unless a concrete deployment requirement calls for it.
