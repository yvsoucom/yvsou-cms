<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Http\Controllers\Admin;

use App\Http\Controllers\Admin\CustomConfigSettingsController;
use App\Models\User;
use App\Services\CustomPageSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class CustomConfigSettingsControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_current_locale_page_content(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('admin.setcustomconfig.edit'))
            ->assertOk()
            ->assertViewHas('locale', app()->getLocale())
            ->assertViewHas('pages');
    }

    public function test_regular_users_cannot_open_custom_page_settings(): void
    {
        $member = User::factory()->create(['role' => 'user']);

        $this->actingAs($member)
            ->get(route('admin.setcustomconfig.edit'))
            ->assertForbidden();
    }

    public function test_incomplete_page_content_is_rejected_before_file_update(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->from(route('admin.setcustomconfig.edit'))
            ->post(route('admin.setcustomconfig.update'), [
                'about' => 'About',
                'contact' => '',
                'terms' => 'Terms',
                'privacy' => 'Privacy',
            ])
            ->assertSessionHasErrors('contact');
    }

    public function test_controller_rejects_a_locale_outside_the_configured_allowlist(): void
    {
        config(['yvsou_config.LANGUAGESET' => ['en', 'zh']]);
        app()->setLocale('fr');

        $this->expectException(HttpException::class);
        app(CustomConfigSettingsController::class)->edit(app(CustomPageSettingsService::class));
    }
}
