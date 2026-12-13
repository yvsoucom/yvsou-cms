# Security review notes

This document records the security controls and operational boundaries introduced during the December 2026 repository review.

## Booking file relay

- Booking requests are available only to authenticated users and are rate-limited.
- Only the post owner may upload a response file.
- Only the requester and post owner may download a relayed file.
- Files are stored on Laravel's private local disk, never under a public storage URL.
- Uploads are limited to 20 MiB and an explicit document/image extension allowlist.
- A database migration creates the booking table and foreign-key relationships.
- Booking status is checked under a row lock before a file is attached to a booking.

## WebSocket service

- The service is disabled by default (WEBSOCKET_ENABLED=false).
- Both Workerman and Swoole require an Authorization Bearer token at connection time.
- The token must be active and include messages.read or messages.write.
- Sending requires messages.write; delivery requires messages.read.
- The legacy anonymous broadcast behavior has been removed. Only direct user-targeted messages are accepted.
- User IDs are derived from the authenticated token, never from client-supplied identity fields.
- Message payloads are bounded to 4,000 characters, with a per-connection limit of 30 messages per minute.
- Both implementations run one worker until a shared cross-worker connection broker is introduced; increasing worker counts would otherwise break recipient routing.
- The server binds to loopback by default. Deploy behind a TLS-terminating reverse proxy before enabling it.
- ws:start and ws:control start refuse to start while the service is disabled.

## Remote API integration

- The remote-call route is an administrator-only POST endpoint with rate limiting.
- URL and query parameters are validated.
- Outbound requests require an exact HTTPS host allowlist in REMOTE_API_ALLOWED_HOSTS.
- Redirects are disabled and remote errors do not expose exception details.

## Operational verification still required

The repository CI workflow has repeatedly returned GitHub Actions startup_failure before any job was created. This is not a test pass or a code-level failure. The full PHPUnit suite and frontend production build must complete on an available runner before the branch is considered release-ready.

For deployments, configure TLS at the reverse proxy, keep WebSocket listeners on loopback, set a restrictive remote API host allowlist, and use short-lived least-privilege API tokens.
