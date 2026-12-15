<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Http\Controllers\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    public function test_unsupported_locale_is_not_used_to_resolve_a_language_file(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        config(['yvsou_config.LANGUAGESET' => ['en', 'zh']]);
        app()->setLocale('fr');

        $this->actingAs($admin)
            ->get(route('admin.setcustomconfig.edit'))
            ->assertNotFound();
    }
}
