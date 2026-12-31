# YVSOU Plugin SDK for PHP

Framework-independent PHP 8.2+ SDK primitives for the YVSOU Plugin Registration Protocol v1.

## Requirements

- PHP 8.2+
- ext-sodium
- ext-json

The package has no Laravel, Symfony, HTTP-client, database, scheduler, or process-manager dependency. It is suitable for Laravel, Symfony, native PHP, CLI workers, and other PHP applications.

## Install from this VCS package branch

Add the repository to the consuming project's `composer.json`:

```json
{
  "repositories": [
    {
      "type": "vcs",
      "url": "https://github.com/yvsoucom/yvsou-cms"
    }
  ],
  "require": {
    "yvsou/plugin-sdk": "dev-plugin-sdk-v1"
  }
}
```

The `plugin-sdk-v1` branch is intentionally a standalone Composer package root. It contains its own root `composer.json`, SDK source, and protocol specification. This lets Composer install the package from the Core repository without copying the SDK into each plugin.

## API

Package release baseline: **1.0.0** (source commit is pinned by consuming Composer manifests).

Use `Yvsou\\PluginSdk\\Protocol` for canonical JSON, Base64url, Ed25519 key IDs, registration/poll/runtime metadata/request transcripts, signatures, and verification.

The SDK provides protocol primitives. Applications still own secure durable key storage, outbound HTTPS transport, polling schedules/backoff, and process lifecycle. Core remains the authority for approval, enablement, scopes, disablement, and revocation.

See [protocol-v1.md](protocol-v1.md) for the normative wire contract.
