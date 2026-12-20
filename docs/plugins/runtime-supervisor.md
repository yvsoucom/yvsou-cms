# Plugin runtime supervisor (dev-4)

## Scope

The first supervisor layer persists instance intent and observed systemd state.
It controls only pre-provisioned systemd units named
`yvsou-plugin@<plugin-id>.service`. It does not install units, deploy plugin
code, provision databases, issue delegated credentials, proxy requests, or
declare a plugin healthy.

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

The unit must bind only to a loopback or otherwise private listener. Network
policy must prevent direct access to the Core database and unrelated host
services. The Core gateway is the only supported ingress path.

## State semantics

- `desired_state` records the requested lifecycle state.
- `observed_state` records the last systemd observation; it is not a health
  assertion.
- `health_checked_at` is a systemd observation timestamp, not an HTTP health
  check timestamp.
- `last_error` stores only an exception class, never command output.

## Security constraints

Plugin IDs are strictly validated and must also be in the explicit allowlist.
The systemd executable, verb, and unit prefix are fixed. Commands are passed as
an argument vector without a shell. No plugin-supplied path, executable,
environment, unit name, or command is accepted.

## Not yet enabled for production

Do not enable plugin activation or gateway routing based on this supervisor
alone. Production activation remains blocked until independent HTTP health
checks, delegated credential issuance/validation, Core API scope enforcement,
gateway request isolation, database provisioning, and lifecycle integration
tests are complete.
