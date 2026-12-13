<?php
// SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\MailSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class MailSettingEncryptionTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function smtp_passwords_are_encrypted_at_rest_and_decrypted_for_runtime_use(): void
    {
        MailSetting::updateSettings(['password' => 'test-smtp-secret']);

        $storedValue = MailSetting::query()->where('key', 'password')->value('value');

        self::assertNotSame('test-smtp-secret', $storedValue);
        self::assertSame('test-smtp-secret', MailSetting::getSettings()['password']);
    }

    #[Test]
    public function submitting_an_empty_password_preserves_the_existing_secret(): void
    {
        MailSetting::updateSettings(['password' => 'test-smtp-secret']);
        MailSetting::updateSettings(['password' => '']);

        self::assertSame('test-smtp-secret', MailSetting::getSettings()['password']);
    }
    #[Test]
    public function encrypted_password_payload_is_not_rewritten_when_decryption_fails(): void
    {
        $encryptedLookingValue = base64_encode(json_encode([
            'iv' => 'invalid-iv',
            'value' => 'ciphertext',
            'mac' => 'invalid-mac',
        ], JSON_THROW_ON_ERROR));

        MailSetting::query()->updateOrCreate(
            ['key' => 'password'],
            ['value' => $encryptedLookingValue]
        );

        $before = MailSetting::query()->where('key', 'password')->value('value');
        $settings = MailSetting::getSettings();
        $after = MailSetting::query()->where('key', 'password')->value('value');

        self::assertArrayNotHasKey('password', $settings);
        self::assertSame($before, $after);
    }

    #[Test]
    public function unknown_mail_setting_keys_are_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        MailSetting::updateSettings(['arbitrary_key' => 'unexpected']);
    }

    #[Test]
    public function administrator_settings_page_never_renders_the_saved_smtp_password(): void
    {
        MailSetting::updateSettings(['password' => 'sensitive-smtp-password']);
        $admin = \App\Models\User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get('/admin/setmail/edit')
            ->assertOk()
            ->assertDontSee('sensitive-smtp-password');
    }

}
