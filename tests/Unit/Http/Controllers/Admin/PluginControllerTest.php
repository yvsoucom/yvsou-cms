<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
declare(strict_types=1);

namespace Tests\Unit\Http\Controllers\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class PluginControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_open_plugin_manager(): void
    {
        $this->get(route('admin.plugins.index'))->assertRedirect(route('login'));
    }

    public function test_regular_user_cannot_open_plugin_manager(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $this->actingAs($user)->get(route('admin.plugins.index'))->assertForbidden();
    }

    public function test_admin_sees_read_only_isolated_runtime_status(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $plugin = 'BoundaryFixture' . bin2hex(random_bytes(3));
        $directory = base_path('plugins/' . $plugin);
        File::ensureDirectoryExists($directory);
        File::put($directory . '/plugin.json', json_encode([
            'name' => $plugin,
            'version' => '1.0.0',
            'type' => 'application',
        ]));

        try {
            $this->actingAs($admin)
                ->get(route('admin.plugins.index'))
                ->assertOk()
                ->assertViewIs('admin.plugins.index')
                ->assertSee($plugin)
                ->assertSee('Not loaded by Core; isolated runtime pending')
                ->assertSee('Core does not load plugin PHP, views, routes, filters, shortcodes, or migrations.')
                ->assertDontSee('enabled.flag')
                ->assertDontSee('admin.plugins.toggle')
                ->assertDontSee('admin.plugins.switch');
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function test_legacy_plugin_mutation_routes_are_not_registered(): void
    {
        self::assertFalse(Route::has('admin.plugins.toggle'));
        self::assertFalse(Route::has('admin.plugins.switch'));
        self::assertFalse(Route::has('admin.plugins.destroy'));
    }

    public function test_admin_cannot_upload_plugin_code_into_core(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)
            ->post(route('admin.plugins.upload'))
            ->assertServiceUnavailable();

        self::assertDirectoryDoesNotExist(base_path('plugins/UnsafePlugin'));
        self::assertFileDoesNotExist(base_path('plugin-escape.txt'));
    }
}
