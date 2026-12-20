<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Services\Plugins;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class PluginRuntimeRegistry
{
    private const TABLE = 'plugin_runtime_deployments';

    /**
     * Invalidate any prior runtime proof after database credentials change.
     * This method never marks a runtime healthy or enables a plugin.
     */
    public function invalidateForCredentialChange(string $plugin, int $credentialVersion): void
    {
        if (preg_match('/\\A[A-Za-z0-9][A-Za-z0-9_-]{0,63}\\z/D', $plugin) !== 1) {
            throw new InvalidArgumentException('The plugin name is invalid.');
        }

        if ($credentialVersion < 1) {
            throw new InvalidArgumentException('The credential version must be positive.');
        }

        DB::transaction(function () use ($plugin, $credentialVersion): void {
            DB::table(self::TABLE)->insertOrIgnore([
                'plugin_name' => $plugin,
                'desired_state' => 'disabled',
                'observed_state' => 'absent',
                'generation' => 0,
                'credential_version' => $credentialVersion,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table(self::TABLE)
                ->where('plugin_name', $plugin)
                ->lockForUpdate()
                ->first();

            DB::table(self::TABLE)
                ->where('plugin_name', $plugin)
                ->update([
                    'desired_state' => 'disabled',
                    'observed_state' => 'unknown',
                    'generation' => DB::raw('generation + 1'),
                    'credential_version' => $credentialVersion,
                    'supervisor_instance_id' => null,
                    'protocol_version' => null,
                    'runtime_identity' => null,
                    'verified_at' => null,
                    'verification_expires_at' => null,
                    'updated_at' => now(),
                ]);
        }, 5);
    }

    /**
     * Revoke any prior runtime identity before plugin code is removed.
     * Database configuration and plugin-owned data are deliberately preserved.
     */
    public function invalidateForCodeRemoval(string $plugin): void
    {
        if (preg_match('/\A[A-Za-z0-9][A-Za-z0-9_-]{0,63}\z/D', $plugin) !== 1) {
            throw new InvalidArgumentException('The plugin name is invalid.');
        }

        DB::transaction(function () use ($plugin): void {
            DB::table(self::TABLE)->insertOrIgnore([
                'plugin_name' => $plugin,
                'desired_state' => 'disabled',
                'observed_state' => 'absent',
                'generation' => 0,
                'credential_version' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table(self::TABLE)
                ->where('plugin_name', $plugin)
                ->lockForUpdate()
                ->first();

            DB::table(self::TABLE)
                ->where('plugin_name', $plugin)
                ->update([
                    'desired_state' => 'disabled',
                    'observed_state' => 'unknown',
                    'generation' => DB::raw('generation + 1'),
                    'supervisor_instance_id' => null,
                    'protocol_version' => null,
                    'runtime_identity' => null,
                    'verified_at' => null,
                    'verification_expires_at' => null,
                    'updated_at' => now(),
                ]);
        });
    }

    /**
     * Read-only eligibility hint. Final routing must also consult the trusted
     * supervisor/gateway; this Core registry cannot establish runtime trust.
     */
    public function hasCurrentVerification(string $plugin, string $packageDigest, int $credentialVersion): bool
    {
        if (preg_match('/\A[a-f0-9]{64}\z/D', $packageDigest) !== 1) {
            return false;
        }

        return DB::table(self::TABLE)
            ->where('plugin_name', $plugin)
            ->where('desired_state', 'active')
            ->where('observed_state', 'healthy')
            ->where('package_digest', $packageDigest)
            ->where('credential_version', $credentialVersion)
            ->whereNotNull('supervisor_instance_id')
            ->whereNotNull('protocol_version')
            ->whereNotNull('runtime_identity')
            ->whereNotNull('verified_at')
            ->where('verification_expires_at', '>', now())
            ->exists();
    }

    /**
     * Persist an administrator-selected driver without claiming that a
     * supervisor or runtime is installed. Changing the preference revokes
     * prior runtime verification and keeps the plugin disabled.
     */
    public function setRequestedDriver(string $plugin, string $driver): void
    {
        if (preg_match('/\A[A-Za-z0-9][A-Za-z0-9_-]{0,63}\z/D', $plugin) !== 1) {
            throw new InvalidArgumentException('The plugin name is invalid.');
        }

        if (!in_array($driver, ['process', 'podman', 'docker'], true)) {
            throw new InvalidArgumentException('The requested runtime driver is invalid.');
        }

        DB::transaction(function () use ($plugin, $driver): void {
            DB::table(self::TABLE)->insertOrIgnore([
                'plugin_name' => $plugin,
                'desired_state' => 'disabled',
                'observed_state' => 'absent',
                'generation' => 0,
                'requested_driver' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $current = DB::table(self::TABLE)
                ->where('plugin_name', $plugin)
                ->lockForUpdate()
                ->first();

            if ($current !== null && $current->requested_driver === $driver) {
                return;
            }

            DB::table(self::TABLE)->where('plugin_name', $plugin)->update([
                'requested_driver' => $driver,
                'desired_state' => 'disabled',
                'observed_state' => 'unknown',
                'generation' => DB::raw('generation + 1'),
                'supervisor_instance_id' => null,
                'protocol_version' => null,
                'runtime_identity' => null,
                'verified_at' => null,
                'verification_expires_at' => null,
                'updated_at' => now(),
            ]);
        });
    }

    /** Return the stored administrator preference, never a capability claim. */
    public function requestedDriver(string $plugin): ?string
    {
        $driver = DB::table(self::TABLE)
            ->where('plugin_name', $plugin)
            ->value('requested_driver');

        return is_string($driver) && in_array($driver, ['process', 'podman', 'docker'], true)
            ? $driver
            : null;
    }

}
