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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;
use ZipArchive;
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

    public function test_regular_user_cannot_mutate_plugins(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        $this->actingAs($user)
            ->post(route('admin.plugins.toggle', 'DefaultTheme'))
            ->assertForbidden();

        $this->actingAs($user)
            ->delete(route('admin.plugins.destroy', 'DefaultTheme'))
            ->assertForbidden();

        $this->actingAs($user)
            ->post(route('admin.plugins.switch'), ['theme' => 'DefaultTheme'])
            ->assertForbidden();

        $this->actingAs($user)
            ->post(route('admin.plugins.upload'))
            ->assertForbidden();
    }

    public function test_default_theme_cannot_be_disabled_or_deleted(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->post(route('admin.plugins.toggle', 'DefaultTheme'))
            ->assertForbidden();

        $this->actingAs($admin)
            ->delete(route('admin.plugins.destroy', 'DefaultTheme'))
            ->assertForbidden();
    }

    public function test_enabled_plugin_cannot_be_deleted(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $plugin = 'EnabledPluginTest' . bin2hex(random_bytes(3));
        $directory = base_path('plugins/' . $plugin);

        File::ensureDirectoryExists($directory);
        File::put($directory . '/plugin.json', json_encode(['name' => $plugin]));
        File::put($directory . '/enabled.flag', '');

        try {
            $this->actingAs($admin)
                ->delete(route('admin.plugins.destroy', $plugin))
                ->assertForbidden();

            self::assertDirectoryExists($directory);
            self::assertFileExists($directory . '/enabled.flag');
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function test_theme_switch_rejects_a_disabled_theme(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $theme = 'DisabledThemeTest' . bin2hex(random_bytes(3));
        $directory = base_path('plugins/' . $theme);
        $activeTheme = config('theme.active');

        File::ensureDirectoryExists($directory);
        File::put($directory . '/plugin.json', json_encode(['name' => $theme, 'type' => 'theme']));

        try {
            $this->actingAs($admin)
                ->post(route('admin.plugins.switch'), ['theme' => $theme])
                ->assertForbidden();

            self::assertSame($activeTheme, config('theme.active'));
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function test_admin_can_toggle_an_installed_plugin(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $plugin = 'TogglePluginTest' . bin2hex(random_bytes(3));
        $directory = base_path('plugins/' . $plugin);

        File::ensureDirectoryExists($directory);
        File::put($directory . '/plugin.json', json_encode(['name' => $plugin]));

        Artisan::shouldReceive('call')->once()->with('config:clear')->andReturn(0);
        Artisan::shouldReceive('call')->once()->with('route:clear')->andReturn(0);
        Artisan::shouldReceive('call')->once()->with('view:clear')->andReturn(0);

        try {
            $this->actingAs($admin)
                ->post(route('admin.plugins.toggle', $plugin))
                ->assertRedirect();

            self::assertFileExists($directory . '/enabled.flag');
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function test_plugin_upload_rejects_zip_slip_entries(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $temporaryDirectory = sys_get_temp_dir() . '/yvsou-plugin-upload-' . bin2hex(random_bytes(6));
        File::ensureDirectoryExists($temporaryDirectory);
        $archivePath = $temporaryDirectory . '/unsafe-plugin.zip';

        $zip = new ZipArchive();
        self::assertSame(true, $zip->open($archivePath, ZipArchive::CREATE));
        $zip->addFromString('../plugin-escape.txt', 'must not be extracted');
        $zip->addFromString('UnsafePlugin/plugin.json', json_encode(['name' => 'UnsafePlugin']));
        $zip->close();

        try {
            $this->actingAs($admin)
                ->from(route('admin.plugins.index'))
                ->post(route('admin.plugins.upload'), [
                    'plugin_zip' => new UploadedFile($archivePath, 'unsafe-plugin.zip', 'application/zip', null, true),
                ])
                ->assertRedirect(route('admin.plugins.index'))
                ->assertSessionHasErrors('plugin_zip');

            self::assertFileDoesNotExist(base_path('plugin-escape.txt'));
            self::assertDirectoryDoesNotExist(base_path('plugins/UnsafePlugin'));
        } finally {
            File::deleteDirectory($temporaryDirectory);
        }
    }

}
