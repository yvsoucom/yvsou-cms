SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-FileContributor: Lican Huang
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

# Plugin mTLS identity and certificate lifecycle

## Status

This document defines the required lifecycle and activation gate. It does not
claim that certificate issuance, a TLS terminator, or mTLS enforcement is
already deployed. The repository currently has no verified production ingress,
reverse-proxy, systemd, container, or Kubernetes TLS configuration to bind this
policy to. Plugin instances must remain unavailable until that deployment
boundary is implemented and tested. Runtime eligibility is determined by the
trusted Plugin SupervisorManager registry, not environment flags.

## Identity model

Every running service instance has an immutable, unique instance ID. A plugin
slug identifies a product; it is not an instance identity. Examples:

- Core service instance: `core-prod-01`
- EduPlugin instance: `edu-prod-01`
- MoneyPlugin instance: `money-prod-01`

The Plugin SupervisorManager registry is the runtime source for instance
routing and status. The authoritative identity lifecycle must bind each
instance ID to its plugin slug (or the Core service role), environment,
approved endpoint/service identity, lifecycle status, certificate serial
number and SHA-256 fingerprint, validity interval, and issuance/renewal/
revocation audit metadata. A hostname, IP address, HTTP header, or
self-declared plugin ID is never sufficient identity.

Use a URI Subject Alternative Name (SAN) as the certificate identity, with a
stable namespace such as:

`spiffe://yvsou/<environment>/plugins/<plugin-slug>/instances/<instance-id>`

Core has its own service identity under a separate `core` namespace. The URI
is an identity convention; it does not imply that a SPIFFE/SPIRE control plane
is already installed. The registry and TLS listener must verify the exact
SAN-to-instance mapping and allowed certificate extended key usage.

## Certificate roles and trust

Use a private PKI dedicated to service-to-service traffic:

- Keep the root CA private key offline or in a tightly controlled HSM.
- Use a constrained issuing intermediate; never distribute CA private keys to
  Core or plugin workloads.
- Issue unique certificates per instance and role. At minimum distinguish
  client-auth and server-auth usage; separate keys/certificates for inbound
  server and outbound client roles are preferred.
- Validate the full chain, validity interval, key usage, extended key usage,
  exact URI SAN, and current registry state. For outbound TLS, also validate
  the destination server name/hostname.
- Do not use self-signed leaf certificates, wildcard identities, shared
  plugin certificates, or a shared private key across instances.
- Prefer modern TLS (TLS 1.3; TLS 1.2 only where required with a hardened
  cipher policy). Disable plaintext service endpoints.

mTLS authenticates the service instance, not the end user. Keep the user's
short-lived, narrowly scoped delegation credential as a separate authorization
layer. A request is accepted only when the mTLS peer identity, plugin slug,
registered instance, delegation audience, subject, expiry, and requested
scope all agree.

## Provisioning and issuance

1. An operator or trusted provisioning controller creates a pending instance
   record and assigns its immutable instance ID and allowed service endpoint.
2. The target instance generates its private key locally. The key must be
   non-exportable where supported; otherwise it is stored only in a protected
   secret store or a read-only runtime credential mount.
3. The instance sends a CSR through an authenticated provisioning channel.
   The issuer verifies the pending registry record and requested SAN/role;
   callers cannot choose arbitrary SANs or request a different plugin identity.
4. The issuer signs a short-lived leaf certificate and records its serial,
   fingerprint, SAN, role, validity, issuer, and registry binding.
5. The certificate and chain are delivered to that instance only. Private keys
   never leave the instance and are never stored in Git, container images,
   application database rows, frontend responses, logs, or ordinary backups.
6. The instance proves possession of the private key in an mTLS handshake.
   Provisioning changes the registry state to active only after verification.

The issuing API must authenticate and authorize operators/controllers,
rate-limit requests, prevent duplicate or conflicting instance IDs, validate
CSRs, and audit every state transition. A plugin must not self-register as
trusted merely by presenting a certificate it generated.

## Runtime authentication

Both communication directions require mTLS:

- Core to Plugin: Core validates the plugin server certificate against the
  registered plugin instance and expected service name. The plugin validates
  Core's client certificate. Core then sends the short-lived user delegation
  credential in the request.
- Plugin to Core: Core's TLS listener validates the plugin client certificate
  and maps its verified URI SAN to an active registry record before the
  introspection controller consumes the delegation credential. The credential
  audience must be bound to the intended instance, not merely the plugin slug.

A plugin pool may contain multiple instances, but each instance has a distinct
identity and certificate. If a request is routed to a different instance, its
audience must be valid for that explicitly registered pool policy; do not
silently treat every instance with the same slug as interchangeable.

Never trust `X-Plugin-ID`, `X-Client-Cert`,
`X-Forwarded-Client-Cert`, or similar client-supplied headers. Preferred
deployment: terminate mTLS at the application-facing listener so the
application can obtain the actual TLS peer certificate. If TLS terminates at a
proxy, the proxy must strip all externally supplied identity headers, validate
the client certificate, inject authenticated metadata over a separately
protected proxy-to-app channel, and prevent direct access to the app listener.
The application must authenticate that proxy channel. Merely reading a
forwarded certificate header is not mTLS.

## Renewal and rotation

- Use short-lived leaf certificates with automated renewal well before expiry;
  define alert thresholds and retry/backoff so issuer outages do not cause a
  fleet-wide expiry event.
- Generate a new key and CSR for renewal; do not require indefinite reuse of
  the old private key.
- Permit a controlled overlap in which old and new certificates are both
  valid for the same registered instance. Confirm the new certificate works
  in both directions before retiring the old one.
- Atomically switch runtime credentials and reload/restart safely. Never write
  partially issued files over active credentials.
- Retire the old serial/fingerprint after successful rollout. Keep overlap
  bounded and auditable.
- Rotate issuing intermediates with an explicit trust-overlap period. Rotate
  the root only with a planned trust-bundle migration and tested rollback.
- Monitor certificate expiry, renewal failures, trust-bundle age, and clock
  skew. Time synchronization is a security dependency.

## Revocation, compromise, and retirement

The supervisor registry and TLS enforcement layer must support immediate
disablement of an instance and rejection of all its certificates, including
still-unexpired certificates. Maintain a revocation source suitable for the
TLS termination point (for example, CRL, OCSP, or an online registry check);
define cache bounds so revocation is not silently delayed. Short leaf
lifetimes are defense in depth, not a substitute for revocation.

For suspected compromise:

1. Mark the instance and affected certificate serials revoked.
2. Make all Core and plugin listeners reject the identity; disable its
   outbound credentials and service registration.
3. Revoke outstanding delegation credentials for that instance/audience.
4. Preserve security audit metadata, but do not preserve or log private keys.
5. Rebuild the instance from a trusted image, generate a new key, and issue a
   new certificate only after investigation and explicit re-authorization.

Retirement disables the instance first, revokes all its leaf certificates,
removes routing and provisioning permissions, then securely destroys runtime
private-key material. Never reassign an old instance ID to a different
workload.

## CA compromise and recovery

A compromised leaf requires revoking that instance's certificates and
re-provisioning it. A compromised issuing intermediate requires stopping
issuance, revoking the intermediate, distributing a replacement trust chain,
and reissuing affected leaves. A root compromise requires a controlled
root-CA replacement and trust-bundle migration across every service; assume
all certificates under that root are untrusted. Keep recovery procedures and
trust-bundle backups offline and test them periodically.

Backups may contain public certificates, registry metadata, and audit records,
but never unencrypted private keys or CA signing keys. Restore procedures must
not reactivate revoked identities.

## Audit and observability

Record instance ID, plugin slug, certificate serial/fingerprint, issuer,
certificate role, decision, failure category, timestamp, request ID, and
registry state changes. Never record private-key material, full certificate
private data, bearer delegation tokens, or authorization headers. Keep clock
synchronization and append-only or tamper-evident audit retention.

Alert on unknown SANs, revoked/expired certificates, failed renewal, repeated
handshake failures, unexpected certificate changes, issuer outages, and
administrative registry changes.

## Required tests and activation gate

Before either plugin can be enabled, automated integration tests must prove:

- valid registered Core and plugin identities succeed in both directions;
- missing client certificate, untrusted CA, wrong SAN, wrong EKU, expired
  certificate, revoked serial, disabled instance, and unknown instance fail;
- a valid certificate for one plugin/instance cannot impersonate another;
- spoofed forwarded-certificate/plugin-ID headers cannot authenticate;
- correct mTLS with missing, expired, replayed, wrong-audience, wrong-subject,
  or insufficient-scope delegation credentials fails;
- correct delegation credentials presented by the wrong instance fail;
- renewal overlap works, the retired old certificate is rejected, and CA
  rotation works without accepting untrusted chains;
- revocation takes effect within the documented maximum propagation time;
- application and proxy logs never contain private keys or bearer tokens;
- direct access that bypasses the trusted TLS terminator is impossible.

Activation additionally requires deployment-specific evidence: listener and
proxy configuration, private-key provisioning, registry/issuer operations,
revocation distribution, renewal automation, monitoring/alerts, recovery
runbooks, and end-to-end tests. A configuration flag or successful HTTPS
request alone does not satisfy this gate.
