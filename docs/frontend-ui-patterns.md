<!--
SPDX-FileCopyrightText: 2025-2026 Lican Huang
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
-->

# Laravel frontend UI patterns

Copyright (c) 2025-2026 Lican Huang

This document records the first reusable management-interface pattern for yvsou-cms.
The Laravel Core remains responsible for routes, authentication, authorization, and
business rules. Blade templates only present actions that the server has authorized;
hiding a link is never an authorization boundary.

## Layout layers

- `layouts.app`: existing public-site frame, global verification gate, flash messages,
  public header/footer, and Vite/fallback asset loading.
- `layouts.admin`: authenticated management workspace, sidebar, context bar, and
  responsive content area. It extends `layouts.base` directly and intentionally does not
  render the public header/footer inside the management shell.
- `admin/*` pages: page-specific content rendered in `admin-content`.

## Visual patterns

- Use a slate neutral foundation with blue as the primary action/active-navigation color.
- Use consistent page titles, short descriptions, and a responsive card grid for
  management entry points.
- Keep navigation labels text-based and include an active state.
- Use a one-column sidebar above the workspace on narrow screens and a fixed-width
  vertical sidebar at large breakpoints.
- Support both light and dark Tailwind variants.
- Keep page content within a readable maximum width and use consistent spacing.

## Authorization and navigation

- Wrap administrator-only navigation and cards in the same server-side authorization
  directives already used by the application.
- Preserve route middleware as the enforcement layer. UI visibility must not grant
  permission to perform an action.
- Do not move domain ownership or domain-right calculations into Blade.

## Next implementation steps

1. Continue standardizing shared form, table, button, alert, and confirmation patterns.
2. Expand browser coverage to the child-domain and metadata forms and the rights editor.
3. Apply the established Laravel patterns to the independent Vue frontend without coupling
   it to Blade or moving authorization out of Core.

## Responsive navigation and administration rollout

- The public header uses a structured desktop navigation and a native HTML `details`/`summary`
  mobile disclosure, so the mobile menu remains functional even when JavaScript assets are
  unavailable. The disclosure labels its controlled navigation region with `aria-controls`.
- The public header and footer are not rendered inside authenticated administration routes;
  the management shell provides its own account actions and navigation.
- Profile, user center, plugin manager, mail settings, custom-page settings, and platform
  broadcast pages use the shared administration layout.
- Keep the default public-site header and footer unchanged on non-administration routes.
- The Playwright suite includes a narrow-viewport administration journey covering the
  dashboard, profile, plugin manager, mail settings, custom-page settings, broadcast, and
  user-center screens. Mobile menu behavior remains a separate public-header test to add.

## Shared page heading component

- Management pages use the shared `x-admin.page-heading` component for consistent
  page titles, explanatory text, and optional action content.
- Keep page-specific forms and data tables in their page templates; share presentation
  primitives without moving business logic into Blade components.

## Domain workspace reference screen

- The domain overview remains a public-site page and continues to use `layouts.app`;
  it is not part of the authenticated administration shell.
- The overview is organized into a domain identity header, primary content actions,
  domain/group action menus, membership statistics, visibility controls, applications,
  hierarchy breadcrumb, and subdomain list.
- Child-domain creation and metadata editing share the `domain-form-card` pattern.
  Multilingual fields retain the existing language set and validation rules.
- The rights editor uses a horizontally scrollable table. Radio inputs associate with
  the corresponding per-role form through the HTML `form` attribute, avoiding invalid
  form elements wrapped around table rows.
- The view redesign preserves existing route names, form methods, hidden domain IDs,
  group membership states, and server-side authorization. Presentation changes do not
  grant permissions or replace controller/middleware enforcement.
- The overview now shows post creation only when the current user has `WRITEDIR`, child
  creation only with `ADDSUB`, and metadata, rights, group-management, and visibility
  controls only to the domain owner or an administrator accepted by `canUpdateDomainRights`.
- The child-domain form GET route now checks `ADDSUB` and rejects inactive parent paths;
  the POST route continues to repeat the authorization and active-parent checks.
- The rights editor explains that directory read/write, child creation, and directory
  visibility are independent rights. Its radio groups have accessible labels, validation
  summaries are shown on domain forms, and keyboard focus indicators are visible in both
  light and dark themes.
- Feature tests cover a directory writer who lacks `ADDSUB`, a user who has `ADDSUB`, and
  permission-aware visibility of post versus domain-management actions.
- Playwright covers the domain overview at a narrow viewport for a directory writer and
  checks that the owner receives the domain-management menus.
- The localized domain title falls back to the domain path when no title is available
  in the current locale, so the page still has a meaningful heading.


## Shared Blade form primitives

- Reuse the existing `x-input-label`, `x-text-input`, `x-input-error`, `x-primary-button`, `x-secondary-button`, and `x-danger-button` components rather than creating parallel controls.
- `x-form-field` standardizes associated labels, required indicators, optional hints, and field-level validation output. It accepts the input ID, visible label, validation key, and required state; the field control remains in the caller's slot.
- `x-form-error-summary` renders an accessible summary only when validation messages exist. It accepts an optional message list and heading, so it can also be reused for non-default error bags.
- Domain child creation and metadata editing now use the shared field and summary components. Their field names, hidden domain identity values, routes, methods, and validation rules are unchanged.
- Keep controls and business rules in the page/controller; shared components own presentation and accessibility only.

## Shared action, feedback, and table components

- Keep using `x-primary-button`, `x-secondary-button`, and `x-danger-button`; their original component names and default button types remain compatible, while their visual treatment is standardized for blue primary, neutral secondary, and rose danger actions. Caller-supplied classes continue to override or extend defaults.
- Use `x-alert` for inline feedback. Its `type` is `info`, `success`, `warning`, or `error`; informational/success messages use a polite status announcement, while warning/error messages use an assertive alert announcement.
- Use `x-responsive-table` around wide tables. It provides a horizontally scrollable, keyboard-focusable region with an accessible label; table structure and row actions remain owned by the page.
- Use `x-confirm-dialog` when an action should require an explicit confirmation. It renders a trigger and accessible modal, protects the submission with CSRF, supports POST plus method spoofing, and accepts a named `fields` slot for hidden inputs. It does not replace backend authorization or validation.
- The existing `x-modal` now exposes dialog semantics (`role=dialog`, `aria-modal=true`, and an accessible label). Existing modal call sites remain supported.
- The domain overview uses shared alerts and confirmation dialogs for leaving a domain and changing a public domain's visibility. The rights editor uses the shared alert, error-summary, and responsive-table components.
- Confirmation is intentionally applied to state-changing/destructive actions; routine navigation and reversible low-impact actions should not receive unnecessary dialogs.


## Shared button adoption — 17 December 2026

- The domain overview now uses the shared primary and secondary button components for post actions, membership actions, and visibility actions. The domain rights editor and child-domain create/edit forms use the same primary button.
- The confirmation dialog delegates its trigger and submit controls to the shared primary, secondary, and danger button components. The dialog variant selects primary or danger styling; cancel remains a non-submitting secondary button.
- Button defaults remain deliberate: primary and danger buttons submit by default, secondary buttons do not. Callers can explicitly override type for form-specific behavior.
- The conversion changes presentation only. Existing form methods, action URLs, CSRF fields, hidden domain identifiers, and controller authorization remain unchanged.
- Feature tests verify the shared button colors and default/overridden button types, in addition to the existing confirmation-dialog method-spoofing and accessibility coverage.


## Post detail action and responsive table adoption — 17 December 2026

- The post detail information table is wrapped in `x-responsive-table`, giving the region a keyboard focus target and an accessible label without changing the table's row or cell semantics.
- Post trash and permanent deletion use `x-confirm-dialog` instead of browser-native `confirm()` prompts. Trash retains PATCH; permanent deletion retains DELETE and Laravel's CSRF/method-spoofing behavior.
- Each dialog uses a post-specific name so its Alpine modal events cannot collide with another post action in the same page.
- The confirmation text continues to come from the existing translation keys. The shared component owns the dialog presentation; the existing controller remains responsible for ownership, mapping, and trash-state validation.


## Administration plugin manager adoption — 17 December 2026

- The plugin manager uses `x-alert` for successful operation feedback and `x-form-error-summary` for upload validation failures.
- The installed-plugin listing uses `x-responsive-table` with a descriptive accessible region label.
- ZIP upload uses `x-form-field` and `x-primary-button`, retaining the existing file input name, accepted MIME/extensions, required state, upload route, and multipart encoding.
- Deleting a disabled, non-active plugin uses `x-confirm-dialog` with a plugin-specific modal name and the existing DELETE route. The UI now also hides deletion for the active theme, matching the controller's existing 403 rule.
- Enable/disable and theme activation remain direct actions because they are reversible state changes; permanent deletion alone requires explicit confirmation.
