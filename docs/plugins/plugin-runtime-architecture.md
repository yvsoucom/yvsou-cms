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
    |-- applies Core authentication when a Core user token is present
    |-- routes only to the registered plugin service
    |
    +---- HTTPS / private local transport ----> EduPlugin process ----> Edu database
    |
    +---- HTTPS / private local transport ----> MoneyPlugin process --> Money database

Plugin process -- HTTPS + same user's bearer token --> Core REST API
```

The browser never chooses a plugin backend URL. The Core gateway resolves the registered service address. For same-host installations the address can be loopback/private socket; for remote installations it is an HTTPS service URL reachable only through the configured deployment/network policy.

### Authentication

- Public plugin routes are explicitly marked public and receive no token.
- Protected plugin routes receive the same Core user bearer token used by Vue.
- A plugin validates that token by calling Core's documented identity endpoint (for example, `GET /api/v1/auth/me`) with the bearer token. It must not accept a user ID or role from request parameters as proof of identity.
- Calls to Core that concern the current user forward that same user token over HTTPS. Core performs its normal token and permission checks.
- No general-purpose plugin token is issued for ordinary public or user-initiated requests.
- Any future non-user background integration requiring access to Core must be designed as a separate, narrowly scoped machine operation; it must not reuse a user's token or introduce a universal plugin credential.

### Availability and routing

The Plugin Manager stores each plugin's lifecycle state and service endpoint. The gateway routes only when the plugin is enabled and its service is healthy.

- Disabled: stop the process and stop routing. Return a documented unavailable response (404 when hiding the route is intended; 503 when reporting temporary unavailability).
- Enabled but starting/unhealthy: return 503 with a stable error body and retry guidance.
- Healthy: route the request and preserve the caller's Authorization header only over trusted HTTPS/private transport.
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
- Inject secrets into the plugin process through a protected environment/secret mount, never command-line arguments.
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
8. Add lifecycle, isolation, token-forwarding, public-route, user-ownership, failure, and resource-limit tests.

Do not claim full process isolation until the service supervisor, OS/container restrictions, independent database credentials, and gateway routing are implemented and tested.
