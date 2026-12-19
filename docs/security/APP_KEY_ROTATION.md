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

Laravel's config/app.php already maps APP_PREVIOUS_KEYS to the framework's previous decryption keys. Use it to avoid making existing encrypted database credentials unreadable during a controlled rotation.

1. Back up the database and keep the backup access-controlled.
2. Generate a new random 32-byte key. Do not reuse a key from another application.
3. Set APP_KEY to the new key and APP_PREVIOUS_KEYS to a comma-separated list containing the old key(s), newest previous key first.
4. Deploy the same current and previous key set to every Core instance and worker. Clear/rebuild Laravel's configuration cache and restart long-running workers.
5. Verify that existing encrypted plugin database configuration can still be decrypted and that newly stored values are encrypted with the new key.
6. Re-encrypt retained ciphertext under the new key before retiring the old key. Keep previous keys until all data and retained backups that require them have expired or have been deliberately migrated.
7. Remove retired keys from APP_PREVIOUS_KEYS and restart all instances.

Do not rotate APP_KEY by simply replacing it and deleting the old key. Any ciphertext that has not been re-encrypted will become unreadable. Conversely, keeping an old key indefinitely extends the impact of its compromise. For a suspected compromise, prioritize re-encryption and removal of the compromised key, and follow the incident-response process.

## Backups and logs

- The automatic updater excludes the live .env file from its application backup. The updater does not modify .env, so rollback must leave the current live environment file in place rather than restore an old copy.
- Database backups can contain encrypted plugin credentials. Restrict backup directory access and retention; a database backup combined with an application key can expose the underlying credentials.
- Never log APP_KEY, previous keys, decrypted plugin connection payloads, database passwords, or raw credential-delivery envelopes. Log exception classes and non-sensitive operation identifiers instead of unfiltered exception text.
- Never return encryption keys or decrypted database connection details to the Vue frontend or third-party plugin code.

## Plugin runtime credential delivery

Core currently stores plugin connection metadata encrypted and keeps activation blocked until an isolated runtime is deployed and verified. A future credential broker must use authenticated, recipient-bound envelope encryption and must not send plaintext credentials through ordinary plugin requests, logs, or frontend responses. Do not enable credential delivery until that protocol is implemented and independently tested.
