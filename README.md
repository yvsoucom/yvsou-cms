# YVSOU Plugin SDK for PHP

Framework-independent PHP 8.2+ protocol primitives for the YVSOU Plugin Registration Protocol v1.

Requires `ext-sodium` and `ext-json`. Works in Laravel, Symfony, native PHP, CLI workers, and other PHP applications. It deliberately does not depend on a framework, HTTP client, database, scheduler, or process manager.

The `Yvsou\\PluginSdk\\Protocol` class implements the shared canonical transcript, Ed25519 signing/verification, Base64url, key ID, and Core receipt verification primitives. Framework adapters provide durable secret storage, outbound HTTPS transport, scheduling/backoff, and application integration.

Read the normative wire contract in [protocol-v1.md](../../docs/plugins/protocol-v1.md). All language SDKs must pass the same conformance contract and vectors.

This package source currently lives in the Core monorepo under `packages/plugin-sdk-php`; it is not yet published to Packagist or a standalone Composer VCS repository. Do not add an invented package URL. The standalone distribution/release repository is a separate packaging step.
