<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Http\Controllers\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class UpdaterControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_check_for_updates(): void
    {
        $this->get(route('admin.updater.check'))->assertRedirect(route('login'));
    }

    public function test_non_admin_cannot_run_or_check_the_updater(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        $this->actingAs($user)
            ->get(route('admin.updater.check'))
            ->assertForbidden();

        $this->actingAs($user)
            ->post(route('admin.updater.run'))
            ->assertForbidden();
    }

    public function test_admin_update_check_flashes_the_service_result(): void
    {
        config([
            'version.github_repo' => 'example/yvsou-cms',
            'version.app_version' => '1.0.0',
        ]);
        Http::fake([
            'https://api.github.com/repos/example/yvsou-cms/releases/latest' => Http::response([
                'tag_name' => '2.0.0',
            ], 200),
        ]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->from('/admin/updater')
            ->actingAs($admin)
            ->get(route('admin.updater.check'))
            ->assertRedirect('/admin/updater')
            ->assertSessionHas('update_check.outdated', true)
            ->assertSessionHas('update_check.latest', '2.0.0');
    }
}
