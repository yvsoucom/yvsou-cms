<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Feature\Encryption;

use App\Services\Plugins\PluginCredentialKeyRotator;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PluginCredentialKeyRotatorTest extends TestCase
{
    use RefreshDatabase;

    public function test_previous_key_credentials_are_reencrypted_and_runtime_proof_is_invalidated(): void
    {
        $oldRaw = random_bytes(32);
        $newRaw = random_bytes(32);
        $oldKey = 'base64:' . base64_encode($oldRaw);
        $newKey = 'base64:' . base64_encode($newRaw);
        $payload = json_encode([
            'driver' => 'mysql',
            'host' => 'db.internal',
            'database' => 'plugin_db',
            'username' => 'plugin_user',
            'password' => 'never-log-this-secret',
        ], JSON_THROW_ON_ERROR);
        $oldCiphertext = (new Encrypter($oldRaw, 'AES-256-CBC'))->encryptString($payload);

        DB::table('plugin_database_connections')->insert([
            'plugin_name' => 'KeyRotationPlugin',
            'driver' => 'mysql',
            'credential_version' => 4,
            'encrypted_config' => $oldCiphertext,
            'requires_reconfirmation' => false,
            'verified_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('plugin_runtime_deployments')->insert([
            'plugin_name' => 'KeyRotationPlugin',
            'desired_state' => 'active',
            'observed_state' => 'healthy',
            'generation' => 9,
            'package_digest' => str_repeat('a', 64),
            'credential_version' => 4,
            'verified_at' => now(),
            'verification_expires_at' => now()->addHour(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $oldAppKey = config('app.key');
        $oldPreviousKeys = config('app.previous_keys', []);

        try {
            config([
                'app.key' => $newKey,
                'app.previous_keys' => [$oldKey],
            ]);
            app()->forgetInstance('encrypter');

            $rotator = app(PluginCredentialKeyRotator::class);
            self::assertSame(1, $rotator->reencryptPreviousKeyCredentials());

            $stored = DB::table('plugin_database_connections')->where('plugin_name', 'KeyRotationPlugin')->first();
            self::assertSame(5, (int) $stored->credential_version);
            self::assertNull($stored->verified_at);
            self::assertSame($payload, (new Encrypter($newRaw, 'AES-256-CBC'))->decryptString($stored->encrypted_config));
            self::assertSame(0, $rotator->reencryptPreviousKeyCredentials(), 'A second pass must be idempotent.');

            $runtime = DB::table('plugin_runtime_deployments')->where('plugin_name', 'KeyRotationPlugin')->first();
            self::assertSame('disabled', $runtime->desired_state);
            self::assertSame('unknown', $runtime->observed_state);
            self::assertSame(10, (int) $runtime->generation);
            self::assertSame(5, (int) $runtime->credential_version);
            self::assertNull($runtime->verified_at);
            self::assertNull($runtime->verification_expires_at);
        } finally {
            config([
                'app.key' => $oldAppKey,
                'app.previous_keys' => $oldPreviousKeys,
            ]);
            app()->forgetInstance('encrypter');
        }
    }

    public function test_current_key_credentials_are_not_rotated_or_version_bumped(): void
    {
        $key = random_bytes(32);
        $payload = json_encode(['driver' => 'sqlite', 'database' => '/runtime/plugin/db.sqlite'], JSON_THROW_ON_ERROR);
        $ciphertext = (new Encrypter($key, 'AES-256-CBC'))->encryptString($payload);
        $appKey = config('app.key');
        $previousKeys = config('app.previous_keys', []);

        try {
            config(['app.key' => 'base64:' . base64_encode($key), 'app.previous_keys' => []]);
            app()->forgetInstance('encrypter');

            DB::table('plugin_database_connections')->insert([
                'plugin_name' => 'CurrentKeyPlugin',
                'driver' => 'sqlite',
                'credential_version' => 2,
                'encrypted_config' => $ciphertext,
                'requires_reconfirmation' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            self::assertSame(0, app(PluginCredentialKeyRotator::class)->reencryptPreviousKeyCredentials());
            self::assertSame(2, (int) DB::table('plugin_database_connections')->where('plugin_name', 'CurrentKeyPlugin')->value('credential_version'));
        } finally {
            config(['app.key' => $appKey, 'app.previous_keys' => $previousKeys]);
            app()->forgetInstance('encrypter');
        }
    }
}
