# Plugin runtime supervisor (dev-4)

This branch is stacked on the Core isolation-boundary change: no legacy in-process plugin or theme loader is part of the runtime control path.

## Scope

The supervisor persists instance intent and observed runtime state. It controls
only pre-provisioned systemd units named
`yvsou-plugin@<plugin-id>.service`. It does not install units, deploy plugin
code, provision databases, issue delegated credentials, or proxy requests.

The supervisor is disabled by default. Set `PLUGIN_RUNTIME_ENABLED=true`
only after the host operator has installed and reviewed the unit template,
and configure a comma-separated `PLUGIN_RUNTIME_ALLOWED` allowlist containing
only provisioned plugin IDs.

## Host unit requirements

The host-managed template must use a dedicated `DynamicUser=yes`, a read-only
application tree, explicit writable paths only, private temporary storage,
restricted address families and capabilities, resource limits, and
`NoNewPrivileges=yes`. Secrets must be delivered using systemd credentials
or an equivalent protected mount; never place database passwords or signing
keys in unit names, command-line arguments, environment values visible to
plugin processes, or Core HTTP responses.

The unit must bind only to a loopback listener. Network policy must prevent
direct access to the Core database and unrelated host services. The Core
gateway is the only supported ingress path.

## Health and state semantics

- `desired_state` records the requested lifecycle state.
- `observed_state` is `healthy` only when systemd reports the unit active and
  the fixed HTTP `/health` endpoint returns HTTP 200 with JSON
  `{"status":"ok"}`.
- An active unit without a successful health response is `unhealthy`; an
  inactive unit is `stopped`; other systemd states are `failed`.
- Health probes accept only literal IPv4 127/8 or IPv6 ::1 addresses, use a
  fixed path, do not follow redirects, and have short connection/overall
  timeouts. DNS names, external addresses, credentials, query strings, and
  custom URL paths are rejected to prevent SSRF and redirect-based escape.
- `health_checked_at` is set only when an active unit was probed.
- `last_error` stores only an exception class, never command output.

Systemd active state and this health check are operational signals only; they
do not prove user identity, delegated authorization, or business API safety.

## Security constraints

Plugin IDs are strictly validated and must also be in the explicit allowlist.
The systemd executable, verb, and unit prefix are fixed. Commands are passed as
an argument vector without a shell. No plugin-supplied path, executable,
environment, unit name, or command is accepted.

## Not yet enabled for production

Do not enable plugin activation or gateway routing based on this supervisor
alone. Production activation remains blocked until delegated credential
issuance/validation, Core API scope enforcement, gateway request isolation,
database provisioning, and lifecycle integration tests are complete.
