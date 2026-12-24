SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-FileContributor: Lican Huang
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

# Independent plugin deployment

## Trust boundary

Core does not accept, extract, stage, install, or execute plugin packages.
A plugin release is deployed by its own hosting environment using its own
deployment pipeline, container platform, process manager, or static hosting
provider. Plugin artifacts and secrets never enter the Core application tree.

## Deployment requirements

A plugin owns its runtime, dependencies, configuration, database, secrets,
health checks, logs, scaling, backups, updates, and recovery. It may run on
the same physical server as Core or on a remote server. It may expose a
frontend and REST API, or operate as a backend-only REST service.

## Core integration

Core does not register plugin instances, store plugin endpoints, issue
instance credentials, poll plugin health, proxy plugin requests, or activate
plugin processes. Core provides generic user authentication and permission
APIs. The plugin uses those APIs when it needs Core-owned identity or data.

A frontend-backed plugin is opened at its own deployment URL and calls its
own REST API directly. A backend-only plugin uses the same backend-to-Core
REST contract without a browser setup flow.

## Failure isolation

A plugin's deployment or runtime failure is handled by that plugin's
hosting environment. It must not prevent Core from starting or serving
unrelated functionality. Core-dependent operations fail closed when Core is
unavailable; plugin-local work can continue independently.
