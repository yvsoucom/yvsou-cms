<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services\Plugins;

use App\Services\Plugins\PluginRuntimeRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class PluginRuntimeRegistryTest extends TestCase
{
    use RefreshDatabase;

    public function test_runtime_registry_requires_current_complete_unexpired_verification(): void
    {
        $plugin = 'RuntimeRegistryTest';
        $digest = str_repeat('a', 64);
        $now = now();

        DB::table('plugin_runtime_deployments')->insert([
            'plugin_name' => $plugin,
            'desired_state' => 'active',
            'observed_state' => 'healthy',
            'generation' => 4,
            'package_digest' => $digest,
            'supervisor_instance_id' => 'supervisor-test',
            'protocol_version' => 1,
            'runtime_identity' => 'plugin-runtime-test',
            'credential_version' => 7,
            'verified_at' => $now,
            'verification_expires_at' => $now->copy()->addMinutes(5),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $registry = app(PluginRuntimeRegistry::class);

        self::assertTrue($registry->hasCurrentVerification($plugin, $digest, 7));
        self::assertFalse($registry->hasCurrentVerification($plugin, $digest, 6));
        self::assertFalse($registry->hasCurrentVerification($plugin, str_repeat('b', 64), 7));
        self::assertFalse($registry->hasCurrentVerification($plugin, 'invalid-digest', 7));

        DB::table('plugin_runtime_deployments')
            ->where('plugin_name', $plugin)
            ->update(['verification_expires_at' => $now->copy()->subSecond()]);

        self::assertFalse($registry->hasCurrentVerification($plugin, $digest, 7));
    }

    public function test_code_removal_invalidates_runtime_identity_but_preserves_credential_version(): void
    {
        $now = now();
        DB::table('plugin_runtime_deployments')->insert([
            'plugin_name' => 'RemovedPlugin',
            'desired_state' => 'active',
            'observed_state' => 'healthy',
            'generation' => 9,
            'package_digest' => str_repeat('d', 64),
            'supervisor_instance_id' => 'supervisor-old',
            'protocol_version' => 1,
            'runtime_identity' => 'runtime-old',
            'credential_version' => 12,
            'verified_at' => $now,
            'verification_expires_at' => $now->copy()->addMinutes(5),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        app(PluginRuntimeRegistry::class)->invalidateForCodeRemoval('RemovedPlugin');

        $record = DB::table('plugin_runtime_deployments')
            ->where('plugin_name', 'RemovedPlugin')
            ->first();

        self::assertSame('disabled', $record->desired_state);
        self::assertSame('unknown', $record->observed_state);
        self::assertSame(10, (int) $record->generation);
        self::assertSame(12, (int) $record->credential_version);
        self::assertNull($record->supervisor_instance_id);
        self::assertNull($record->protocol_version);
        self::assertNull($record->runtime_identity);
        self::assertNull($record->verified_at);
        self::assertNull($record->verification_expires_at);
    }

    public function test_unverified_default_registry_state_is_not_eligible(): void
    {
        DB::table('plugin_runtime_deployments')->insert([
            'plugin_name' => 'RuntimeUnverified',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        self::assertFalse(
            app(PluginRuntimeRegistry::class)->hasCurrentVerification(
                'RuntimeUnverified',
                str_repeat('c', 64),
                0
            )
        );
    }
    public function test_credential_change_atomically_revokes_runtime_verification_and_advances_generation(): void
    {
        $now = now();
        DB::table('plugin_runtime_deployments')->insert([
            'plugin_name' => 'CredentialRotationPlugin',
            'desired_state' => 'active',
            'observed_state' => 'healthy',
            'generation' => 3,
            'package_digest' => str_repeat('e', 64),
            'supervisor_instance_id' => 'supervisor-before-rotation',
            'protocol_version' => 1,
            'runtime_identity' => 'runtime-before-rotation',
            'credential_version' => 4,
            'verified_at' => $now,
            'verification_expires_at' => $now->copy()->addMinutes(5),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $registry = app(PluginRuntimeRegistry::class);
        $registry->invalidateForCredentialChange('CredentialRotationPlugin', 5);

        $record = DB::table('plugin_runtime_deployments')
            ->where('plugin_name', 'CredentialRotationPlugin')
            ->first();

        self::assertSame('disabled', $record->desired_state);
        self::assertSame('unknown', $record->observed_state);
        self::assertSame(4, (int) $record->generation);
        self::assertSame(5, (int) $record->credential_version);
        self::assertNull($record->supervisor_instance_id);
        self::assertNull($record->protocol_version);
        self::assertNull($record->runtime_identity);
        self::assertNull($record->verified_at);
        self::assertNull($record->verification_expires_at);
    }

    public function test_credential_change_rejects_invalid_plugin_names_and_versions(): void
    {
        $registry = app(PluginRuntimeRegistry::class);

        foreach ([['../outside', 1], ['InvalidPlugin', 0], ['InvalidPlugin', -1]] as [$plugin, $version]) {
            try {
                $registry->invalidateForCredentialChange($plugin, $version);
                self::fail('Invalid credential-change input was accepted.');
            } catch (InvalidArgumentException) {
                self::assertDatabaseMissing('plugin_runtime_deployments', [
                    'plugin_name' => $plugin,
                ]);
            }
        }
    }

}
