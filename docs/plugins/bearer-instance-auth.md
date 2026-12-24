SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-FileContributor: Lican Huang
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

# Plugin authentication boundary

There is no Core-managed plugin instance identity or permanent plugin bearer
credential.

Plugins are independent REST applications. They use their own server-side
configuration and validate user authentication through Core's generic,
documented REST authentication and permission APIs. Core does not authenticate
a plugin as a named instance and does not store credentials for calling a
plugin.

A plugin must not receive a Core administrator token or an unrestricted
long-lived user token in browser code. User credentials must be appropriately
scoped, protected in transit with HTTPS, and handled according to the Core
API's normal token rules.

Plugins without a frontend use the same backend-to-Core REST authentication
boundary. No browser pairing, instance registration, health handshake, client
certificate, or secret-delivery workflow is required.

Each plugin owns its own secrets, rotation, revocation, storage, and operational
recovery. Core owns only its users, credentials, scopes, and authorization
decisions.
