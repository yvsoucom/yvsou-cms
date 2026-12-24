<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
declare(strict_types=1);

namespace Tests\Unit\Http\Controllers\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class PluginControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_open_the_plugin_information_page(): void
    {
        $this->get(route('admin.plugins.index'))->assertRedirect(route('login'));
    }

    public function test_regular_user_is_forbidden_from_the_plugin_information_page(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $this->actingAs($user)->get(route('admin.plugins.index'))->assertForbidden();
    }

    public function test_admin_sees_independent_plugin_architecture_without_a_core_registry(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)
            ->get(route('admin.plugins.index'))
            ->assertOk()
            ->assertViewIs('admin.plugins.index')
            ->assertSee('Independent plugin services')
            ->assertSee('Optional ZIP source scan')
            ->assertSee('does not extract, install, or execute');
    }

    public function test_core_exposes_optional_scan_but_not_plugin_installation(): void
    {
        self::assertTrue(Route::has('admin.plugins.scan'));
        self::assertFalse(Route::has('admin.plugins.upload'));
    }
}
