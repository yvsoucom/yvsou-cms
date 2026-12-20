<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Services\Plugins;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use JsonException;

/**
 * Re-encrypt retained plugin database configurations under the current APP_KEY.
 *
 * Laravel's configured encrypter may decrypt with APP_PREVIOUS_KEYS, while
 * encryption always uses APP_KEY. This service detects ciphertext that is
 * already decryptable by the current key, avoiding needless version churn.
 * It never returns or logs decrypted configuration data.
 */
final class PluginCredentialKeyRotator
{
    private const TABLE = 'plugin_database_connections';

    public function reencryptPreviousKeyCredentials(): int
    {
        $cipher = (string) config('app.cipher');
        $configuredKey = config('app.key');

        if (!is_string($configuredKey) || $configuredKey === '' || !in_array($cipher, ['AES-128-CBC', 'AES-256-CBC', 'AES-128-GCM', 'AES-256-GCM'], true)) {
            throw new RuntimeException('The current application encryption configuration is invalid.');
        }

        $currentKey = str_starts_with($configuredKey, 'base64:')
            ? base64_decode(substr($configuredKey, 7), true)
            : $configuredKey;

        if (!is_string($currentKey) || !Encrypter::supported($currentKey, $cipher)) {
            throw new RuntimeException('The current application encryption key is invalid.');
        }

        $currentEncrypter = new Encrypter($currentKey, $cipher);
        $rotated = 0;

        DB::table(self::TABLE)
            ->where('requires_reconfirmation', false)
            ->orderBy('id')
            ->chunkById(100, function ($rows) use ($currentEncrypter, &$rotated): void {
                foreach ($rows as $row) {
                    $rotated += $this->reencryptRow((int) $row->id, $currentEncrypter) ? 1 : 0;
                }
            });

        return $rotated;
    }

    private function reencryptRow(int $id, Encrypter $currentEncrypter): bool
    {
        return DB::transaction(function () use ($id, $currentEncrypter): bool {
            $row = DB::table(self::TABLE)->where('id', $id)->lockForUpdate()->first();

            if ($row === null || (bool) $row->requires_reconfirmation) {
                return false;
            }

            $ciphertext = (string) $row->encrypted_config;

            // A successful current-key-only decrypt proves no migration is needed.
            try {
                $currentEncrypter->decryptString($ciphertext);
                return false;
            } catch (DecryptException) {
                // Continue with Laravel's configured current + previous key set.
            }

            try {
                $plaintext = Crypt::decryptString($ciphertext);
                $decoded = json_decode($plaintext, true, 32, JSON_THROW_ON_ERROR);
                if (!is_array($decoded) || array_is_list($decoded)) {
                    throw new RuntimeException('Stored plugin database configuration has an invalid shape.');
                }

                $replacement = Crypt::encryptString($plaintext);
            } catch (DecryptException|JsonException $exception) {
                // Do not expose ciphertext, plaintext, or low-level crypto errors.
                throw new RuntimeException('A retained plugin database configuration could not be safely re-encrypted.');
            } finally {
                unset($plaintext, $decoded);
            }

            $nextVersion = (int) $row->credential_version + 1;
            if ($nextVersion < 1) {
                throw new RuntimeException('The plugin credential version is invalid.');
            }

            $updated = DB::table(self::TABLE)
                ->where('id', $id)
                ->where('credential_version', $row->credential_version)
                ->where('encrypted_config', $ciphertext)
                ->update([
                    'encrypted_config' => $replacement,
                    'credential_version' => $nextVersion,
                    'verified_at' => null,
                    'updated_at' => now(),
                ]);

            if ($updated !== 1) {
                throw new RuntimeException('The plugin credential record changed during key rotation; retry after reconciliation.');
            }

            app(PluginRuntimeRegistry::class)->invalidateForCredentialChange(
                (string) $row->plugin_name,
                $nextVersion,
            );

            return true;
        }, 3);
    }
}
