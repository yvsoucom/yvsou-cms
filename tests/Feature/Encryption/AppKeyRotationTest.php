<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Feature\Encryption;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Encryption\Encrypter;
use Tests\TestCase;

final class AppKeyRotationTest extends TestCase
{
    public function test_previous_app_key_can_decrypt_existing_ciphertext_after_rotation(): void
    {
        $oldRawKey = random_bytes(32);
        $newRawKey = random_bytes(32);
        $oldKey = 'base64:' . base64_encode($oldRawKey);
        $newKey = 'base64:' . base64_encode($newRawKey);
        $oldEncrypter = new Encrypter($oldRawKey, 'AES-256-CBC');
        $legacyCiphertext = $oldEncrypter->encryptString('plugin-database-secret');

        $previousKey = config('app.key');
        $previousKeys = config('app.previous_keys', []);

        try {
            config([
                'app.key' => $newKey,
                'app.previous_keys' => [$oldKey],
            ]);
            app()->forgetInstance('encrypter');

            $currentEncrypter = app('encrypter');

            self::assertSame('plugin-database-secret', $currentEncrypter->decryptString($legacyCiphertext));

            $newCiphertext = $currentEncrypter->encryptString('new-plugin-database-secret');
            self::assertSame('new-plugin-database-secret', $currentEncrypter->decryptString($newCiphertext));

            $newOnlyEncrypter = new Encrypter($newRawKey, 'AES-256-CBC');
            $this->expectException(DecryptException::class);
            $newOnlyEncrypter->decryptString($legacyCiphertext);
        } finally {
            config([
                'app.key' => $previousKey,
                'app.previous_keys' => $previousKeys,
            ]);
            app()->forgetInstance('encrypter');
        }
    }
}
