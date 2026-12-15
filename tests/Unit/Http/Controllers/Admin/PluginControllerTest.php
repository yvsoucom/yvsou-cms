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
use Tests\TestCase;

final class PluginControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_open_the_plugin_manager(): void
    {
        $this->get(route('admin.plugins.index'))->assertRedirect(route('login'));
    }

    public function test_regular_user_is_forbidden_from_the_plugin_manager(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        $this->actingAs($user)
            ->get(route('admin.plugins.index'))
            ->assertForbidden();
    }

    public function test_admin_can_open_the_plugin_manager_view(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('admin.plugins.index'))
            ->assertOk()
            ->assertViewIs('admin.plugins.index')
            ->assertViewHas('plugins');
    }
}
