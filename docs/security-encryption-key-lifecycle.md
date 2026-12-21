SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
SPDX-FileContributor: Lican Huang
SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

# Application encryption key lifecycle

YVSOU uses Laravel's application encrypter. The current key is configured with
`APP_KEY`; old keys may be listed in `APP_PREVIOUS_KEYS` (comma-separated).
The framework uses previous keys to decrypt values created before a rotation.

## Rules

- Generate a cryptographically random 32-byte key during first installation.
- Never rotate `APP_KEY` as an incidental part of an upgrade or deployment.
- Keep `.env` outside source control and restrict it to the application account
  (normally mode `0600` or an equivalent secret-manager permission).
- Treat a database backup and the matching `.env`/key backup as one recovery set.
  Encrypted database values are not recoverable from the database dump alone.
- Keep backup directories private and encrypt backups at rest and in transit.
- Never put keys, passwords, tokens, or raw process environments in logs.
- Never expose `APP_KEY` or `APP_PREVIOUS_KEYS` to Vue, API responses, plugins,
  plugin environment variables, or plugin-owned databases.

## Planned rotation procedure

1. Take and verify a protected backup of the database and the current key.
2. Generate a new random 32-byte key and configure it as `APP_KEY`.
3. Put the old key in `APP_PREVIOUS_KEYS` so existing encrypted values remain
   decryptable during the transition.
4. Verify mail settings, sessions, encrypted application values, and integrations.
5. Re-encrypt persistent application secrets with the new key before removing the
   old key. Previous-key support enables decryption; it does not by itself rewrite
   encrypted database records.
6. Remove an old key from `APP_PREVIOUS_KEYS` only after confirming no retained
   data, sessions, queued jobs, or backups require it.

Do not perform a key rotation until every persistent encrypted-data store has a
documented re-encryption or retirement procedure. The current CMS does not yet
provide a general-purpose bulk re-encryption command.

## Backup exposure

The updater's rollback snapshot includes application configuration needed to
restore the previous release. That snapshot therefore contains sensitive material
such as `.env` and must be treated as a credential-bearing backup, not as an
ordinary application archive. Limit filesystem access, encrypt off-host copies,
define retention, and securely remove expired snapshots.
