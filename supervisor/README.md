# Host Plugin Supervisor (initial read-only phase)

This is a separate Linux Go service. It is not loaded by Laravel and does not run
plugin code in the Core process.

## Current scope

The first implementation deliberately exposes only:

- `list`: return allowlisted metadata from the supervisor runtime registry.
- `status`: return allowlisted metadata for one immutable instance ID.

All lifecycle mutations (`provision`, `start`, `stop`, `remove`,
`rotate_identity`) and arbitrary execution are rejected. This is intentional:
package signature verification, systemd provisioning, secret delivery, per-instance
mTLS issuance/revocation, and end-to-end delegation checks are not implemented yet.
Plugin activation must remain blocked.

## Security properties

- Linux Unix-domain socket only.
- Exact UID and GID authorization using `SO_PEERCRED` for every connection.
- Root-owned, non-group/world-writable socket parent; socket mode `0660`.
- One request per connection, three-second deadline, 64 KiB request/response limit.
- Strict request JSON decoding: unknown fields and trailing values are rejected.
- Registry parent directories are walked from the filesystem root using
  descriptor-relative `openat` calls with `O_DIRECTORY|O_NOFOLLOW`; every
  directory must be root-owned and not group/world-writable. The final registry
  component is opened relative to the verified parent descriptor with
  `O_NOFOLLOW`, and its opened inode is independently checked with `fstat`.
  Input is limited to 1 MiB. Registry JSON rejects
  unknown fields, trailing values, and invalid UTF-8.
- Responses expose only instance ID, plugin slug, status, and heartbeat timestamp;
  endpoints, certificate paths, private keys, credentials, tokens, and DSNs are
  never returned.
- The process refuses to replace an existing socket path.

## Build and test

From this directory:

```sh
gofmt -w .
go vet ./...
go test -race -count=1 ./...
CGO_ENABLED=0 go build -trimpath -ldflags="-s -w" ./cmd/yvsou-plugin-supervisor
```

## Run

Provision the parent directory and registry through trusted host installation
automation first. Run as root and supply the exact non-root Core service UID/GID:

```sh
./yvsou-plugin-supervisor \
  --socket /run/yvsou/plugin-supervisor/control.sock \
  --registry /run/yvsou/plugin-supervisor/instances.json \
  --allowed-uid 1001 \
  --allowed-gid 1001
```

The numeric identity above is an example only; deployment must resolve the actual
Core service identity. Do not grant the socket group to plugin workloads.

This implementation is an initial control-plane foundation, not production
activation approval. The registry writer, lifecycle engine, package verifier,
systemd adapter, and certificate authority are still pending.
