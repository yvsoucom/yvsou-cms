# Plugin Runtime and Database Provisioning

## Decision

Every backend plugin runs in a separate operating-system process. This applies whether Core and the plugin are installed on the same physical server or on different servers. There is no shared plugin PHP runtime.

The Core CMS remains the control plane. Each plugin is an independently deployable service and owns its data.

## Request architecture

```text
Browser / Vue
    |
    | public request, or Core user bearer token
    v
Core REST Gateway
    |-- verifies plugin is installed, enabled, and routable
    |-- authenticates the Core user and authorizes the requested plugin operation
    |-- issues a short-lived, plugin-specific delegated identity credential
    |-- routes only to the registered healthy plugin service
    |
    +---- HTTPS / private local transport ----> EduPlugin process ----> Edu database
    |
    +---- HTTPS / private local transport ----> MoneyPlugin process --> Money database

Plugin process -- HTTPS + same user's bearer token --> Core REST API
```

The browser never chooses a plugin backend URL. The Core gateway resolves the registered service address. For same-host installations the address can be loopback/private socket; for remote installations it is an HTTPS service URL reachable only through the configured deployment/network policy.

### Authentication and delegated identity

- The browser sends its normal Core user bearer token only to Core. Core remains the sole authority for authenticating the user and checking Core permissions.
- Core must never forward the browser's bearer token into a plugin process or expose it in plugin-facing headers, environment variables, logs, or responses.
- For a protected plugin request, Core creates a short-lived signed delegated credential bound to the plugin ID, Core user ID, plugin audience, expiry, and explicit scopes/permissions. The credential is issued only after Core authenticates and authorizes the request.
- The plugin validates the credential's signature, issuer, audience, plugin ID, expiry, and scopes before acting. A plugin must never accept a user ID, role, or permission supplied only by request parameters.
- When the plugin calls a Core REST API, it presents the delegated credential. Core validates it and enforces the operation's scope and object-level authorization. The original browser bearer token is not involved in plugin-to-Core traffic.
- Public plugin routes are explicitly declared and receive no user identity. They must not infer an authenticated user.
- Delegated credentials are not reusable general-purpose plugin tokens. Background jobs require a separately defined, narrowly scoped machine identity and must not impersonate a user.

### Availability and routing

The Plugin Manager stores each plugin's lifecycle state and service endpoint. The gateway routes only when the plugin is enabled and its service is healthy.

- Disabled: stop the process and stop routing. Return a documented unavailable response (404 when hiding the route is intended; 503 when reporting temporary unavailability).
- Enabled but starting/unhealthy: return 503 with a stable error body and retry guidance.
- Healthy: route the request with the Core-issued delegated credential over a private transport. Never forward the browser Authorization header to the plugin.
- A plugin crash must not crash Core or another plugin.
- Apply per-plugin CPU, memory, process, request, and timeout limits.

## Database provisioning

The Core Plugin Manager provisions the database before starting a plugin.

### SQLite default

For the current single-server SQLite deployment, create one file per plugin outside the public web root, for example:

```text
storage/
  app.sqlite
  plugins/
    edu/edu.sqlite
    money/money.sqlite
```

The plugin process runs under its own OS identity. Its database file and directory are readable/writable only by that identity and the required provisioning/backup administrator. Other plugin identities and the Core web process do not receive write access.

### MySQL / PostgreSQL

For server databases, create a separate database and least-privilege database user for each plugin:

| Service | Database | Database identity |
|---|---|---|
| Core | `yvsou_core` | `core_user` |
| EduPlugin | `yvsou_edu` | `edu_user` |
| MoneyPlugin | `yvsou_money` | `money_user` |

Each plugin database identity has privileges only on its own database/schema. It must not have database-wide administrative privileges.

### Secret handling

- Generate credentials using a cryptographically secure random generator.
- Store credentials in a protected secret store, not in `plugin.json`, source code, logs, or browser-visible configuration.
- On a same-host systemd deployment, use systemd credentials or a root-owned secret file with restrictive permissions. In containers, use Docker/Compose secrets or an equivalent secret mount.
- Inject database credentials into the plugin process through a protected secret mount or systemd credentials, never command-line arguments, browser-visible configuration, or ordinary plugin REST traffic.
- Delegated user credentials are per-request, short-lived, audience-bound, and delivered only to the plugin handling that request; they are not stored as database credentials or persistent environment variables.
- For remote plugin hosts, a deployment agent on that host provisions the database and secret locally. The Core control plane sends only the installation intent and signed/authorized deployment job; it does not expose database passwords in ordinary plugin API traffic.
- Credential rotation is performed by provisioning a replacement secret, updating the service, verifying health, and revoking the old credential.

SQLite does not have database usernames/passwords. Isolation is provided by a separate file, OS user, directory permissions, and process sandbox.

## Plugin package contract

A backend plugin package must declare a versioned manifest. The following is a conceptual contract; exact schema validation must be implemented before packages are accepted:

```json
{
  "manifest_version": 1,
  "name": "EduPlugin",
  "version": "1.0.0",
  "type": "backend",
  "runtime": {
    "kind": "http-service",
    "entrypoint": "bin/start",
    "healthcheck": "/health",
    "listen": "127.0.0.1:0"
  },
  "database": {
    "driver": "sqlite",
    "migrations": "database/migrations"
  },
  "api": {
    "base_path": "/api",
    "public_routes": []
  }
}
```

The actual port/socket is assigned by the Plugin Manager and injected securely at process startup. A manifest cannot choose an arbitrary host, filesystem path, or Core database connection.

Theme-only packages are a separate package type: static assets and templates may be served by Core's presentation layer, but executable backend PHP from a theme must not be loaded into the Core process.

## Lifecycle

| Operation | Required behavior |
|---|---|
| Upload | Validate archive paths, size, signature/checksum and manifest; unpack into a staging directory |
| Audit | Scan source, dependencies, migrations, routes, secrets and requested capabilities before execution |
| Install | Provision isolated database and secret; run plugin migrations in the plugin process against its own database |
| Enable | Verify audit status and dependencies; start process; wait for healthy check; then publish route |
| Disable | Stop accepting new requests; drain in-flight requests; remove route; stop process; retain database |
| Restart | Restart with the same database and current secret; health-check before routing |
| Upgrade | Stage new version; audit; back up plugin database; run versioned plugin migrations; health-check; switch runtime; rollback on failure |
| Uninstall | Stop process and remove routes; revoke credentials; retain data by default; require separate explicit confirmation to delete data |

Never execute a plugin migration using Core's default Laravel database connection.

## Implementation plan

This architecture is a breaking change from the current legacy plugin implementation. The current Core code:
- discovers and loads plugin Laravel service providers in the Core process;
- includes enabled plugin route files in Core's API route registration;
- runs uploaded plugin migrations through Core's default `artisan migrate` connection;
- stores enabled state in filesystem flags.

Those behaviors must be replaced in coordinated stages:

1. Add a persistent plugin registry and versioned manifest validator.
2. Add database provisioning adapters: SQLite first, then MySQL/PostgreSQL with a configured provisioning administrator.
3. Add a process supervisor abstraction with a local systemd/container adapter and a remote deployment-agent contract.
4. Add the Core gateway/reverse-proxy routing registry and health-state handling.
5. Stop loading backend plugin providers and plugin route files into Core.
6. Move plugin migrations and runtime boot to the plugin-owned process/database.
7. Migrate EduPlugin and MoneyPlugin to independent service packages and Core REST APIs.
8. Add lifecycle, isolation, delegated-credential validation, no-browser-token-forwarding, public-route, user-ownership, failure, and resource-limit tests.

Do not claim full process isolation until the service supervisor, OS/container restrictions, independent database credentials, and gateway routing are implemented and tested.
