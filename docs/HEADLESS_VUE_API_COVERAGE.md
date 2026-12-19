<!--
SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-FileContributor: Lican Huang
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
-->

# Headless Vue to Core API coverage audit

This matrix compares the administrative capabilities exposed by the current Laravel administration routes with the current versioned Core API and the Vue administration client. It is an implementation audit, not a declaration that Headless is release-ready.

## Existing Core API coverage

| Capability | Core API v1 | Vue client | Current assessment |
|---|---|---|---|
| Login, logout, current user | `/auth/login`, `/auth/logout`, `/auth/me` | Implemented | Verify token lifecycle and profile editing separately. |
| API scopes and effective domain rights | `/auth/permissions` | Implemented | Backend remains authoritative. |
| Domains and hierarchy | `/domains`, `/domains/trash`, lifecycle endpoints | Implemented | Continue authorization and large-tree tests. |
| Domain memberships and grants | `/domains/{id}/membership`, `members`, `membership-requests`, `grants` | Implemented | Verify every action against the service rules. |
| Posts/content | `/posts`, `/search` and post write/restore endpoints | Implemented | Audit all post lifecycle and association operations. |
| Files/media | `/files` | Implemented | Verify protected download, upload, pagination and deletion. |
| Bookings | `/bookings`, post booking, upload/download, cancel/reject | Implemented | Verify requester/provider workflows and pagination. |
| Messages and notifications | `/messages`, `/notifications` | Implemented | Verify read state and recipient restrictions. |
| Comments/moderation | `/comments`, moderation/approve/reject | Implemented | Verify comment ownership and moderator rights. |
| User administration | `/users` | Implemented | Verify roles, field validation and privilege escalation protection. |
| API tokens and API usage | `/tokens`, `/admin/api-usage` | Implemented | Token creation/revocation and usage display exist. |
| Mail settings | `/admin/settings/mail` | Implemented | Verify secret masking and write authorization. |
| Localized custom/public pages | `/admin/settings/pages` | In progress | Current development is adding localized editing and browser/API tests. |

## Gaps against existing Blade administration

The following Blade routes exist but do not yet have equivalent Core API contracts and complete Vue workflows:

| Existing Blade capability | Blade route/controller | Required Core API/Vue work |
|---|---|---|
| Profile view/update/delete | `/admin/profile/*`, `ProfileController` | Add self-service profile endpoints; password change and account deletion must be explicit, re-authenticated operations. |
| Plugin installation and lifecycle | `/admin/plugins/*`, `PluginController` | Define safe plugin discovery/upload/enable/disable/remove API; enforce admin capability, package validation, filesystem isolation and audit. |
| Theme selection/lifecycle | `ThemeController` and theme routes | Audit actual theme routes and expose only supported safe operations through Core API. |
| CMS updater | `/admin/updater/*`, `UpdaterController` | Decide whether updater is supported in Headless; if yes, provide a narrowly scoped API and safe job/status workflow. |
| Site-wide custom configuration | `/admin/setcustomconfig/*`, `CustomConfigSettingsController` | Compare every setting with current `/admin/settings/pages`; add typed, validated API fields for settings still missing. |
| Broadcast/cast messages | `/admin/castmsg/*`, `CastMsgController` | Add scoped API and Vue workflow if this remains a supported core administration function. |

## Other Vue completeness gaps

- The overview still needs real backend metrics and actionable health/status information; sample/static figures must not appear as production facts.
- The website preview is not a replacement for a complete public-page editor or public website frontend.
- The Settings screen must not imply that disabled, hard-coded fields are saved platform settings.
- Confirm whether categories/taxonomy, audit logs, localization management, navigation/menu management, and extension settings are part of the supported CMS core scope. If they are, each needs a Core API contract and Vue workflow.
- Remove or isolate all fixture/demo records from production mode. A release build must use real Core API data only.
- The current installer is a server-rendered bootstrap wizard. A Vue installer requires a separate restricted installer API and is tracked in the Headless release architecture document.

## Completion rule

A Blade screen is not considered covered merely because a similarly named Vue page exists. A capability is complete only when:

1. the required Core API endpoint exists and is documented in OpenAPI;
2. backend authorization, validation, business logic and audit behavior are tested;
3. Vue calls only that Core API and has loading, empty, error, success and retry states;
4. API-client unit tests and browser workflow tests cover the user operation;
5. a Headless installation can perform the operation without a Blade route or Blade session;
6. Both mode exposes the same result through the shared Laravel backend.

## Audit sequence

1. Close the profile API gap.
2. Audit and close general site settings gaps.
3. Decide and implement the supported extension/theme management API.
4. Decide and implement updater support in Headless.
5. Complete broadcast messaging if retained in the core scope.
6. Complete dashboard metrics, localization, and any confirmed taxonomy/navigation capabilities.
7. Implement the separate Vue installer/bootstrap API and wizard.
8. Verify all three installation modes and both release archives end-to-end.
