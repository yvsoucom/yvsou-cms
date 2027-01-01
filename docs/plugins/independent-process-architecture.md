# Independent plugin process architecture

## Non-negotiable boundary

Core and each plugin are separate applications and separate OS processes. This remains true when they run on the same machine.

- Core never includes, imports, autoloads, or executes plugin implementation classes.
- Core Composer autoload does not map the `Plugins\\` namespace to the plugin submodule directory.
- Core communicates with plugins only over their published HTTPS API endpoints.
- Plugins communicate with Core only through the documented Core APIs and the public `yvsou/plugin-sdk`.
- A plugin owns its process, deployment, storage, database, logs, restarts, and availability monitoring.
- Core does not start, stop, restart, supervise, health-check, or reconcile plugin processes.
- A failed HTTP request is an individual request failure; it does not create a plugin health state or lifecycle action.
- Git submodules are integration-test conveniences only. No independently deployed application may require another repository to be checked out as source code.

## Core responsibilities

Core owns plugin identity and authorization only:

1. Approve Registration: approve the registered public-key identity and allowed scopes.
2. Enable Plugin: grant access to the approved Core API scopes.
3. Disable Plugin: block access immediately while preserving the registration.
4. Revoke: permanently invalidate the identity and its credentials.

Approval does not enable API access. Disable and revoke invalidate credentials through the registration credential generation. Core registration, credentials, delegation tokens, and replay protection are file-backed; they do not use a database or Laravel cache store.

## Request flow

For a Core page containing a plugin shortcode:

1. Core parses the shortcode name and attributes.
2. Core checks that the plugin registration is currently enabled, that the requested scope is approved, and that a registered HTTPS endpoint is present.
3. Core creates a short-lived, audience-bound, one-time user delegation token in the protected file-backed credential ledger. The token is bound to the exact shortcode or filter resource (for example, `shortcode:course-list`) as well as its operation scope.
4. Core sends the shortcode request to the plugin HTTPS endpoint with the token as a Bearer credential.
5. The plugin's SDK `PluginApiKernel` validates the request shape and required operation.
6. The plugin SDK `RegistrationClient` sends the delegation token to Core's introspection endpoint in a signed Ed25519 request body. The token is never put in a URL.
7. Core verifies the plugin's registered key, current enabled state, namespace, audience, scopes, token expiry, one-time consumption, and credential generation.
8. The plugin executes its own handler using the returned Core user subject identifier and its own database.
9. Core validates and sanitizes the returned HTML before inserting it into the page.

The plugin never trusts a user ID, role, scope, or resource supplied by shortcode attributes or browser input. The user subject and delegated resource are derived from Core's one-time token record.

## Current read-only runtime contract

| Plugin | Shortcode | Filter | Required scopes |
|---|---|---|---|
| MoneyPlugin | `[moneyplugin/account-summary]` | `account-count` | `shortcodes.render`, `filters.apply` |
| EduPlugin | `[eduplugin/course-list]` | `course-count` | `shortcodes.render`, `filters.apply` |

The plugin manifests describe the runtime handlers actually implemented. Planned payment, ledger mutation, exam, grading, and score-reporting features are not exposed by these read-only runtimes.

## Runtime packaging

The PHP HTTP runtimes use the framework-neutral public SDK package through each plugin's `runtime/composer.json`. Their Docker images do not install or boot the Core application and do not load the legacy Laravel plugin providers. Each runtime has its own persistent identity file and its own plugin database.

The SDK supplies protocol and dispatch primitives. The plugin owns handler implementations and data access. Java and other language runtimes may implement the same published protocol without sharing PHP source.

## Availability and operations

There are deliberately no plugin `/healthz`, `/api/health`, or `/internal/healthz` routes. The plugin operator's process manager or hosting platform owns availability monitoring, logs, restarts, and deployment. Core learns whether an individual operation succeeded from that operation's HTTP response only.

## Activation gate

Keep production plugin API access disabled until the deployed endpoint has passed an end-to-end test covering registration, signed metadata publication, admin approval, explicit enablement, Core-to-plugin shortcode delegation, plugin-to-Core signed introspection, scope rejection, disable, re-enable with fresh credentials, and revoke. The current integration tests verify the shared SDK kernel and Core signed delegation contract; the deployed plugin HTTP process still requires a full endpoint-level integration test before production activation.
