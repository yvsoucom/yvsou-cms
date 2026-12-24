SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-FileContributor: Lican Huang
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

# Retired: plugin mTLS identity lifecycle

The mTLS-based plugin identity design has been retired for this project. Do not
configure client certificates, SPIFFE identities, CA issuers, certificate
rotation, or mTLS health checks for plugin instances.

The approved transport is HTTPS with a per-instance bearer secret and a
separate short-lived, one-time user delegation token. Server certificate and
hostname verification remain mandatory; only client-certificate
authentication is removed.

The current implementation status and lifecycle requirements are documented
in [bearer-instance-auth.md](bearer-instance-auth.md). Plugin activation must
remain disabled until Supervisor securely provisions and delivers each
instance secret, Core can retrieve it through authenticated local IPC, both
HTTP communication directions are verified, and end-to-end rotation,
revocation, replay, and authorization tests pass.
