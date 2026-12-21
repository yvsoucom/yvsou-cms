<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Http\Controllers\Admin;

use App\Models\User;
use App\Services\PluginPackageManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;
use ZipArchive;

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

        $this->actingAs($user)->get(route('admin.plugins.index'))->assertForbidden();
        $this->actingAs($user)->post(route('admin.plugins.upload'))->assertForbidden();
    }

    public function test_admin_sees_supervisor_registry_state_not_local_plugin_directories(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('admin.plugins.index'))
            ->assertOk()
            ->assertViewIs('admin.plugins.index')
            ->assertViewHas('plugins')
            ->assertViewHas('registryAvailable', false)
            ->assertSee('PluginSupervisorManager registry is unavailable');
    }

    public function test_upload_stages_a_valid_package_outside_the_application_tree(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $temporaryDirectory = sys_get_temp_dir() . '/yvsou-package-test-' . bin2hex(random_bytes(6));
        mkdir($temporaryDirectory, 0700, true);
        $archivePath = $temporaryDirectory . '/release.zip';
        $packageRoot = $temporaryDirectory . '/packages';
        $zip = new ZipArchive();
        self::assertSame(true, $zip->open($archivePath, ZipArchive::CREATE));
        $zip->addFromString('release/plugin.json', json_encode([
            'id' => 'sampleplugin',
            'name' => 'Sample Plugin',
            'version' => '1.2.3',
        ]));
        $zip->addFromString('release/src/Plugin.php', '<?php // inert package fixture');
        $zip->close();

        $this->app->instance(PluginPackageManager::class, new PluginPackageManager($packageRoot));

        try {
            $this->actingAs($admin)
                ->from(route('admin.plugins.index'))
                ->post(route('admin.plugins.upload'), [
                    'plugin_zip' => new UploadedFile($archivePath, 'release.zip', 'application/zip', null, true),
                ])
                ->assertRedirect(route('admin.plugins.index'))
                ->assertSessionHas('success');

            self::assertFileExists($packageRoot . '/sampleplugin/1.2.3/plugin.json');
            self::assertDirectoryDoesNotExist(base_path('plugins/sampleplugin'));
        } finally {
            $this->removeDirectory($temporaryDirectory);
        }
    }

    public function test_package_manager_rejects_zip_slip_paths(): void
    {
        $temporaryDirectory = sys_get_temp_dir() . '/yvsou-package-test-' . bin2hex(random_bytes(6));
        mkdir($temporaryDirectory, 0700, true);
        $archivePath = $temporaryDirectory . '/unsafe.zip';
        $zip = new ZipArchive();
        self::assertSame(true, $zip->open($archivePath, ZipArchive::CREATE));
        $zip->addFromString('../escaped.txt', 'no');
        $zip->addFromString('release/plugin.json', json_encode([
            'id' => 'sampleplugin',
            'name' => 'Sample Plugin',
            'version' => '1.0.0',
        ]));
        $zip->close();

        try {
            $this->expectException(\RuntimeException::class);
            (new PluginPackageManager($temporaryDirectory . '/packages'))->install(
                new UploadedFile($archivePath, 'unsafe.zip', 'application/zip', null, true)
            );
        } finally {
            $this->removeDirectory($temporaryDirectory);
        }
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }
        foreach (new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        ) as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($directory);
    }
}
