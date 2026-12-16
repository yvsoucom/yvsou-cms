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
  responsive content area. It extends `layouts.app` to preserve existing application
  behavior and shared navigation.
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
- The Playwright suite includes mobile menu behavior and a narrow-viewport check for the
  management workspace.
