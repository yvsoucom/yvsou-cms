<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\MailSetting;
use App\Models\User;
use App\Services\ApiTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class AdminSettingsApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_administrator_can_read_mail_settings_without_receiving_the_password(): void
    {
        MailSetting::updateSettings([
            'host' => 'smtp.example.test',
            'password' => 'smtp-secret-value',
        ]);

        $token = $this->tokenFor($this->makeUser('admin'), ['settings.manage']);

        $this->withToken($token)
            ->getJson('/api/v1/admin/settings/mail')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.host', 'smtp.example.test')
            ->assertJsonPath('data.has_password', true)
            ->assertJsonMissingPath('data.password')
            ->assertDontSee('smtp-secret-value');
    }

    public function test_non_administrators_cannot_read_or_update_mail_settings_even_with_the_scope(): void
    {
        $token = $this->tokenFor($this->makeUser('user'), ['settings.manage']);

        $this->withToken($token)
            ->getJson('/api/v1/admin/settings/mail')
            ->assertForbidden();

        $this->withToken($token)
            ->putJson('/api/v1/admin/settings/mail', ['host' => 'smtp.attacker.test'])
            ->assertForbidden();

        $this->assertDatabaseMissing('mail_settings', [
            'key' => 'host',
            'value' => 'smtp.attacker.test',
        ]);
    }

    public function test_administrator_can_update_mail_settings_and_blank_password_preserves_secret(): void
    {
        MailSetting::updateSettings(['password' => 'existing-smtp-secret']);
        $token = $this->tokenFor($this->makeUser('admin'), ['settings.manage']);

        $this->withToken($token)
            ->putJson('/api/v1/admin/settings/mail', [
                'host' => 'smtp.updated.example.test',
                'port' => 2525,
                'encryption' => 'tls',
                'username' => 'mailer',
                'password' => '',
                'from_address' => 'noreply@example.test',
                'from_name' => 'YVSOU CMS',
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.host', 'smtp.updated.example.test')
            ->assertJsonPath('data.port', 2525)
            ->assertJsonPath('data.has_password', true)
            ->assertJsonMissingPath('data.password')
            ->assertDontSee('existing-smtp-secret');

        $storedPassword = MailSetting::query()->where('key', 'password')->value('value');
        self::assertNotSame('existing-smtp-secret', $storedPassword);
        self::assertSame('existing-smtp-secret', Crypt::decryptString($storedPassword));
        self::assertSame('smtp.updated.example.test', config('mail.mailers.smtp.host'));
        self::assertSame(2525, config('mail.mailers.smtp.port'));
    }

    public function test_administrator_can_read_and_update_custom_pages_for_the_current_locale(): void
    {
        $locale = 'zz';
        $directory = resource_path('lang/'.$locale);
        File::makeDirectory($directory, 0755, true, true);
        $previousLocale = App::getLocale();
        config(['yvsou_config.LANGUAGESET' => [$locale]]);
        App::setLocale($locale);

        try {
            $token = $this->tokenFor($this->makeUser('admin'), ['settings.manage']);

            $this->withToken($token)
                ->getJson('/api/v1/admin/settings/pages')
                ->assertOk()
                ->assertJsonPath('data.locale', $locale)
                ->assertJsonPath('data.pages', []);

            $payload = [
                'about' => 'About in test locale',
                'contact' => 'Contact in test locale',
                'terms' => 'Terms in test locale',
                'privacy' => 'Privacy in test locale',
            ];

            $this->withToken($token)
                ->putJson('/api/v1/admin/settings/pages', $payload)
                ->assertOk()
                ->assertJsonPath('data.locale', $locale)
                ->assertJsonPath('data.pages.about', $payload['about']);

            self::assertSame($payload, include $directory.'/pages.php');
        } finally {
            File::deleteDirectory($directory);
            App::setLocale($previousLocale);
        }
    }

    public function test_settings_endpoint_requires_the_dedicated_scope(): void
    {
        $token = $this->tokenFor($this->makeUser('admin'), ['posts.read']);

        $this->withToken($token)
            ->getJson('/api/v1/admin/settings/mail')
            ->assertForbidden();
    }

    private function makeUser(string $role): User
    {
        return User::query()->create([
            'name' => 'settings-'.uniqid(),
            'alias_name' => 'settings-'.uniqid(),
            'email' => 'settings-'.uniqid().'@example.test',
            'password' => Hash::make('test-password'),
            'role' => $role,
        ]);
    }

    private function tokenFor(User $user, array $scopes): string
    {
        return app(ApiTokenService::class)->issue($user, 'user', $scopes, 'settings-test');
    }
}
