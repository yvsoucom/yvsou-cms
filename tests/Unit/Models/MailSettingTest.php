<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\MailSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

final class MailSettingTest extends TestCase
{
    use RefreshDatabase;

    public function test_settings_only_return_supported_keys(): void
    {
        MailSetting::query()->create(['key' => 'host', 'value' => 'smtp.example.test']);
        MailSetting::query()->create(['key' => 'unexpected', 'value' => 'must-not-leak']);

        self::assertSame(
            ['host' => 'smtp.example.test'],
            MailSetting::getSettings()
        );
    }

    public function test_legacy_plaintext_password_is_returned_and_upgraded_at_rest(): void
    {
        MailSetting::query()->create(['key' => 'password', 'value' => 'legacy-secret']);

        $settings = MailSetting::getSettings();
        $storedValue = MailSetting::query()->where('key', 'password')->value('value');

        self::assertSame('legacy-secret', $settings['password']);
        self::assertNotSame('legacy-secret', $storedValue);
        self::assertSame('legacy-secret', Crypt::decryptString($storedValue));
    }

    public function test_blank_password_updates_preserve_existing_encrypted_value(): void
    {
        MailSetting::updateSettings(['password' => 'existing-secret']);
        $before = MailSetting::query()->where('key', 'password')->value('value');

        MailSetting::updateSettings(['password' => '']);

        self::assertSame($before, MailSetting::query()->where('key', 'password')->value('value'));
        self::assertSame('existing-secret', MailSetting::getSettings()['password']);
    }

    public function test_unsupported_setting_names_are_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        MailSetting::updateSettings(['not_a_setting' => 'value']);
    }
}
