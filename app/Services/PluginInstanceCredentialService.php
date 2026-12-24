<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Hash-only storage and lifecycle for per-instance bearer credentials.
 *
 * Plaintext is returned only when provisioned or rotated. Callers must deliver
 * it directly to the target runtime over the trusted local Supervisor channel.
 */
final class PluginInstanceCredentialService
{
    public function provision(string $plugin, string $instanceId): string
    {
        $this->validateIdentity($plugin, $instanceId);

        if (DB::table('plugin_instance_credentials')
            ->where('plugin', $plugin)
            ->where('instance_id', $instanceId)
            ->exists()) {
            throw new RuntimeException('Instance credential already exists; rotate it explicitly.');
        }

        $secret = $this->newSecret();
        DB::table('plugin_instance_credentials')->insert([
            'plugin' => $plugin,
            'instance_id' => $instanceId,
            'credential_hash' => hash('sha256', $secret),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $secret;
    }

    public function rotate(string $plugin, string $instanceId): string
    {
        $this->validateIdentity($plugin, $instanceId);
        $secret = $this->newSecret();

        DB::transaction(function () use ($plugin, $instanceId, $secret): void {
            $credential = DB::table('plugin_instance_credentials')
                ->where('plugin', $plugin)
                ->where('instance_id', $instanceId)
                ->lockForUpdate()
                ->first();

            if ($credential === null || $credential->status !== 'active') {
                throw new RuntimeException('No active instance credential can be rotated.');
            }

            DB::table('plugin_instance_credentials')
                ->where('id', $credential->id)
                ->update([
                    'credential_hash' => hash('sha256', $secret),
                    'rotated_at' => now(),
                    'last_used_at' => null,
                    'updated_at' => now(),
                ]);
        });

        return $secret;
    }

    public function revoke(string $plugin, string $instanceId): void
    {
        $this->validateIdentity($plugin, $instanceId);
        DB::table('plugin_instance_credentials')
            ->where('plugin', $plugin)
            ->where('instance_id', $instanceId)
            ->where('status', 'active')
            ->update([
                'status' => 'revoked',
                'revoked_at' => now(),
                'updated_at' => now(),
            ]);
    }

    /**
     * Verify the secret against the exact plugin and immutable instance ID.
     * Caller-supplied identity metadata is never trusted without this match.
     */
    public function authenticate(string $plugin, string $instanceId, string $secret): bool
    {
        if ($secret === '' || strlen($secret) > 128) {
            return false;
        }

        try {
            $this->validateIdentity($plugin, $instanceId);
        } catch (\\InvalidArgumentException) {
            return false;
        }

        // Serialize verification with rotation/revocation so an old secret
        // cannot win a read-before-rotate race and authenticate afterwards.
        return DB::transaction(function () use ($plugin, $instanceId, $secret): bool {
            $credential = DB::table('plugin_instance_credentials')
                ->where('plugin', $plugin)
                ->where('instance_id', $instanceId)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first(['id', 'credential_hash']);

            if ($credential === null || !hash_equals(
                (string) $credential->credential_hash,
                hash('sha256', $secret)
            )) {
                return false;
            }

            DB::table('plugin_instance_credentials')
                ->where('id', $credential->id)
                ->where('status', 'active')
                ->update(['last_used_at' => now(), 'updated_at' => now()]);

            return true;
        });
    }

    private function newSecret(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    private function validateIdentity(string $plugin, string $instanceId): void
    {
        if (!preg_match('/^[a-z][a-z0-9_-]{1,63}$/', $plugin)
            || !preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{0,127}$/', $instanceId)) {
            throw new \InvalidArgumentException('Invalid plugin instance identity.');
        }
    }
}
