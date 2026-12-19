<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\\Services\\Plugins;

use Illuminate\\Support\\Facades\\DB;

final class PluginRuntimeRegistry
{
    private const TABLE = 'plugin_runtime_deployments';

    /**
     * Invalidate any prior runtime proof after database credentials change.
     * This method never marks a runtime healthy or enables a plugin.
     */
    public function invalidateForCredentialChange(string $plugin, int $credentialVersion): void
    {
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
    }

    /**
     * Read-only eligibility hint. Final routing must also consult the trusted
     * supervisor/gateway; this Core registry cannot establish runtime trust.
     */
    public function hasCurrentVerification(string $plugin, string $packageDigest, int $credentialVersion): bool
    {
        if (preg_match('/\\A[a-f0-9]{64}\\z/D', $packageDigest) !== 1) {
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
}
