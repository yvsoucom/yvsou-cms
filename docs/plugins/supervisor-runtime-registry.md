# Plugin SupervisorManager runtime registry contract

Core discovers plugin services exclusively from the runtime registry written by the trusted host-level Plugin SupervisorManager. It does not load plugin endpoints, enabled flags, identities, or certificates from Laravel configuration, environment variables, plugin directories, or plugin-provided metadata.

## Registry location and ownership

The registry is written atomically to:

`/run/yvsou/plugin-supervisor/instances.json`

The host-level Plugin SupervisorManager owns the registry and its directory. The Core runtime receives read-only access; plugin workloads must not be able to write it. The registry must not be a symlink, must not be group/world writable, and should be mounted or provisioned as root-owned with a dedicated read-only group for Core.

The supervisor refreshes `generated_at` and each instance's `heartbeat_at` at least every 5 seconds. Core fails closed when either heartbeat is more than 20 seconds old. A supervisor outage therefore makes plugin calls unavailable rather than leaving stale instances trusted.

## Schema version 1

```json
{
  "schema_version": 1,
  "generated_at": 1797800000,
  "instances": [
    {
      "instance_id": "instance-edu-0001",
      "plugin": "eduplugin",
      "status": "running",
      "endpoint": "https://127.0.0.1:9443",
      "heartbeat_at": 1797800000,
      "client_cert": "/run/yvsou/plugin-supervisor/identities/instance-edu-0001/core-client.crt",
      "client_key": "/run/yvsou/plugin-supervisor/identities/instance-edu-0001/core-client.key",
      "ca_bundle": "/run/yvsou/plugin-supervisor/identities/instance-edu-0001/plugin-ca.crt"
    }
  ]
}
```

This example is illustrative; the supervisor must generate actual instance IDs, endpoints, and protected paths. The private key must be readable by Core only (POSIX mode 0400 or 0600). Each instance has a unique identity and key material. The supervisor must never publish private-key contents in the registry.

## Lifecycle contract

- Only `running` instances with fresh per-instance and registry heartbeats are eligible.
- `starting`, `stopping`, `stopped`, and `failed` instances are not callable.
- Instance IDs are immutable and unique; plugin slugs may have multiple instances.
- The supervisor atomically replaces the registry after lifecycle transitions.
- The supervisor removes retired instances and their routing records after revocation and shutdown.
- The supervisor provisions and rotates certificates; Core only reads the client certificate/key and trust bundle needed for outbound mTLS.
- Core still issues a short-lived user delegation token for each operation. mTLS authenticates the service instance; the delegation token authorizes the user and operation.

## Important implementation boundary

The Core integration in this change reads the supervisor-generated registry and fails closed on stale or malformed state. It does not itself implement host process creation, systemd/Podman/Docker orchestration, CA issuance, plugin-side mTLS listeners, or revocation distribution. Those belong to the host-level Plugin SupervisorManager and deployment layer and must be completed and integration-tested before enabling EduPlugin or MoneyPlugin.
