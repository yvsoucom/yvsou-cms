SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

# Application encryption-key lifecycle

YVSOU Core uses Laravel's application encryption key for encrypted values such as plugin database connection metadata. Treat APP_KEY as a production secret.

## Initial installation

- Generate a cryptographically random 32-byte key using the installer or a trusted deployment secret manager.
- Do not commit APP_KEY or APP_PREVIOUS_KEYS to Git, package archives, issue reports, or support logs.
- The installer restricts an existing .env file and newly written replacement files to owner-only mode (0600). The PHP process must own the file.
- Prefer injecting secrets from a deployment secret manager or protected process environment when the hosting model supports it.

## Planned key rotation

Laravel's `APP_PREVIOUS_KEYS` configuration permits decryption of ciphertext created with previous keys while all Core instances use the new current key. Encryption always uses the current `APP_KEY`.

1. Back up the Core database and keep the backup access-controlled.
2. Generate a new random 32-byte key. Do not reuse a key from another application.
3. Set `APP_KEY` to the new key and `APP_PREVIOUS_KEYS` to a comma-separated list containing the old key(s), newest previous key first.
4. Deploy the same current and previous key set to every Core instance and worker. Clear/rebuild Laravel's configuration cache and restart long-running workers.
5. Re-encrypt retained plugin credentials using the application service:
   ```php
   app(\\App\\Services\\Plugins\\PluginCredentialKeyRotator::class)->reencryptPreviousKeyCredentials();
   ```
   Run this from a trusted Laravel CLI/Tinker session, never from a public HTTP endpoint. The method returns only the number of records re-encrypted; it does not return or log plaintext. It skips records already encrypted by the current key. If any record cannot be decrypted or validated, it stops with a generic error; do not remove the previous key until every retained record has been reconciled.
6. Re-encryption increments that plugin's credential version and deployment generation, clears verification state, and keeps the plugin disabled. A fresh supervisor credential delivery and isolated verification would be required before a runtime could become eligible again. Current PR code has no credential-delivery transport, so plugin activation remains blocked.
7. Verify that a second run reports zero records to re-encrypt. Retain previous keys until all other encrypted application data and retained backups that require them have expired or been deliberately migrated.
8. Remove retired keys from `APP_PREVIOUS_KEYS`, rebuild configuration cache, and restart all instances and workers.

Do not rotate `APP_KEY` by simply replacing it and deleting the old key. Any ciphertext that has not been re-encrypted will become unreadable. Conversely, keeping an old key indefinitely extends the impact of its compromise. For a suspected compromise, prioritize re-encryption and removal of the compromised key, and follow the incident-response process. The rotation service intentionally does not delete old keys or backups.

## Backups and logs

- The automatic updater excludes the live `.env` file from its application backup. The updater does not modify `.env`, so rollback must leave the current live environment file in place rather than restore an old copy.
- Database backups can contain encrypted plugin credentials. Restrict backup directory access and retention; a database backup combined with an application key can expose the underlying credentials.
- Never log `APP_KEY`, previous keys, decrypted plugin connection payloads, database passwords, or raw credential-delivery envelopes. Log exception classes and non-sensitive operation identifiers instead of unfiltered exception text.
- Never return encryption keys or decrypted database connection details to the Vue frontend or third-party plugin code.

## Plugin runtime credential delivery

The current PR stores plugin connection metadata encrypted and keeps activation blocked until an isolated runtime is deployed and verified. The credential-delivery protocol is specified in `docs/plugins/SUPERVISOR_CONTROL_PROTOCOL.md`, but HPKE envelope encryption, the pinned supervisor encryption-key store, the supervisor credential broker, and runtime secret mounting are not implemented. Do not enable credential delivery until those components and independent leak-prevention tests pass.
