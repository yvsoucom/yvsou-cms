# YVSOU Plugin SDK for PHP

Framework-independent PHP 8.2+ SDK for the YVSOU Plugin Registration Protocol v1.

## Requirements

- PHP 8.2+
- ext-sodium
- ext-json

The package has no Laravel, Symfony, HTTP-client, database, scheduler, or process-manager dependency. It can be used from Laravel, Symfony, native PHP, CLI workers, and other PHP applications.

## Install from the versioned VCS distribution

Add the repository to the consuming project's `composer.json` as a package repository pinned to the SDK source commit:

```json
{
  "repositories": [
    {
      "type": "package",
      "package": {
        "name": "yvsou/plugin-sdk",
        "version": "1.1.0",
        "type": "library",
        "source": {
          "type": "git",
          "url": "https://github.com/yvsoucom/yvsou-cms.git",
          "reference": "PINNED_SDK_COMMIT"
        },
        "autoload": {
          "psr-4": {
            "Yvsou\\PluginSdk\\": "src/"
          }
        }
      }
    }
  ],
  "require": {
    "yvsou/plugin-sdk": "1.1.0"
  }
}
```

The `plugin-sdk-v1` branch is a standalone Composer package root. It contains its own root `composer.json`, SDK source, tests, and normative protocol specification. Consumers pin the exact source commit to avoid floating branch updates.

## Shared implementation

- `Yvsou\\PluginSdk\\Protocol`: canonical JSON, Base64url, Ed25519 key IDs, registration/poll/runtime metadata/request transcripts, signing and verification.
- `Yvsou\\PluginSdk\\RegistrationClient`: Ed25519 identity generation and durable storage, registration submission, signed approval polling, pinned Core receipt verification, short-lived credential request, and signed Core API requests over HTTPS.
- `Yvsou\\PluginSdk\\RegistrationClient` has no framework dependencies. It uses a durable local identity file with restrictive permissions; applications can configure its path with the constructor or `PLUGIN_IDENTITY_FILE`.

The plugin-specific adapters should only supply deployment-specific configuration such as the identity-file path. They must not reimplement protocol transcripts or signing.

Core remains authoritative for registration approval, explicit API enablement, scopes, disablement, and revocation. Plugin process lifecycle remains owner-managed.

See [protocol-v1.md](protocol-v1.md) for the normative wire contract. Run `composer test` for the SDK conformance suite.
