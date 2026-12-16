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

1. Apply the shell to existing administration pages without changing their routes.
2. Establish shared form, table, button, alert, and confirmation patterns.
3. Redesign the domain-management page as a separate domain-workspace pattern, preserving
   its public browsing behavior and current domain authorization semantics.
4. Add browser-level responsive and navigation tests before applying the patterns to Vue.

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

## Shared page heading component\n\n- Management pages use the shared `x-admin.page-heading` component for consistent\n  page titles, explanatory text, and optional action content.\n- Keep page-specific forms and data tables in their page templates; share presentation\n  primitives without moving business logic into Blade components.\n\n## Domain workspace reference screen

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
- The localized domain title falls back to the domain path when no title is available
  in the current locale, so the page still has a meaningful heading.
