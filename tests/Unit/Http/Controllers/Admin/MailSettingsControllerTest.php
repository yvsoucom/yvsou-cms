<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Http\Controllers\Admin;

use App\Models\MailSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class MailSettingsControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_update_mail_transport_settings(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->from('/admin/setmail/edit')
            ->post(route('admin.setmail.update'), [
                'host' => 'smtp.example.test',
                'port' => 587,
                'encryption' => 'tls',
                'username' => 'mailer@example.test',
                'password' => 'smtp-secret',
                'from_address' => 'noreply@example.test',
                'from_name' => 'YVSOU',
            ])
            ->assertRedirect('/admin/setmail/edit')
            ->assertSessionHas('success', 'Mail settings updated.');

        self::assertSame('smtp.example.test', config('mail.mailers.smtp.host'));
        self::assertSame('587', (string) config('mail.mailers.smtp.port'));
        self::assertSame('tls', config('mail.mailers.smtp.encryption'));
        self::assertSame('smtp-secret', MailSetting::getSettings()['password']);
    }

    public function test_invalid_smtp_port_is_rejected_without_persisting_settings(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->from('/admin/setmail/edit')
            ->post(route('admin.setmail.update'), [
                'host' => 'smtp.example.test',
                'port' => 70000,
            ])
            ->assertSessionHasErrors('port');

        $this->assertDatabaseMissing('mail_settings', ['key' => 'host']);
        $this->assertDatabaseMissing('mail_settings', ['key' => 'port']);
    }

    public function test_regular_users_cannot_change_mail_settings(): void
    {
        $member = User::factory()->create(['role' => 'user']);

        $this->actingAs($member)
            ->post(route('admin.setmail.update'), ['host' => 'attacker.example.test'])
            ->assertForbidden();

        $this->assertDatabaseMissing('mail_settings', ['key' => 'host']);
    }
}
