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

final class PluginControllerTest extends TestCase
{
    use RefreshDatabase;

    private string $runtimeRoot;

    protected function setUp(): void
    {
        parent::setUp();

        // Simulate the host administrator provisioning the external runtime root.
        // Core must only validate and reserve paths beneath this directory.
        $this->runtimeRoot = sys_get_temp_dir() . '/yvsou-plugin-runtime-test-' . bin2hex(random_bytes(6));
        File::ensureDirectoryExists($this->runtimeRoot, 0700, true);
        config(['plugin_supervisor.sqlite_root' => $this->runtimeRoot]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->runtimeRoot);

        parent::tearDown();
    }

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
            ->withSession(['success' => 'Plugin settings saved.'])
            ->get(route('admin.plugins.index'))
            ->assertOk()
            ->assertViewIs('admin.plugins.index')
            ->assertViewHas('plugins')
            ->assertSee('role="status"', false)
            ->assertSee('Plugin settings saved.')
            ->assertSee('role="region"', false)
            ->assertSee('Installed plugins table')
            ->assertSee('for="plugin_zip"', false)
            ->assertSee('id="plugin_zip"', false);
    }

    public function test_disabled_non_active_plugin_uses_the_shared_delete_confirmation_dialog(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $plugin = 'DeleteDialogTest' . bin2hex(random_bytes(3));
        $directory = base_path('plugins/' . $plugin);

        File::ensureDirectoryExists($directory);
        File::put($directory . '/plugin.json', json_encode([
            'name' => $plugin,
            'version' => '1.0.0',
            'type' => 'plugin',
        ]));

        try {
            $this->actingAs($admin)
                ->get(route('admin.plugins.index'))
                ->assertOk()
                ->assertSee($plugin)
                ->assertSee('plugin-delete-' . md5($plugin))
                ->assertSee(route('admin.plugins.destroy', $plugin), false)
                ->assertSee('Are you sure you want to permanently delete this plugin?')
                ->assertSee('value="DELETE"', false)
                ->assertSee('role="dialog"', false);
        } finally {
            File::deleteDirectory($directory);
        }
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
            ->post(route('admin.plugins.upload'))
            ->assertForbidden();

        $this->actingAs($user)
            ->post(route('admin.plugins.database', 'AnyPlugin'), ['driver' => 'sqlite'])
            ->assertForbidden();

        $this->actingAs($user)
            ->post(route('admin.plugins.runtime', 'AnyPlugin'), ['driver' => 'process'])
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


    public function test_plugin_lifecycle_rejects_a_symlinked_plugin_directory(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $plugin = 'SymlinkPluginTest' . bin2hex(random_bytes(3));
        $link = base_path('plugins/' . $plugin);
        $target = storage_path('app/testing/' . $plugin);

        File::ensureDirectoryExists($target);
        File::put($target . '/plugin.json', json_encode([
            'name' => $plugin,
            'version' => '1.0.0',
            'type' => 'plugin',
        ]));

        if (!@symlink($target, $link)) {
            File::deleteDirectory($target);
            $this->markTestSkipped('Symbolic links are not available in this test environment.');
        }

        try {
            $this->actingAs($admin)
                ->post(route('admin.plugins.toggle', $plugin))
                ->assertNotFound();

            $this->actingAs($admin)
                ->delete(route('admin.plugins.destroy', $plugin))
                ->assertForbidden();

            self::assertFileDoesNotExist($target . '/enabled.flag');
            self::assertFileExists($target . '/plugin.json');
        } finally {
            if (is_link($link)) {
                unlink($link);
            }
            File::deleteDirectory($target);
        }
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


    public function test_legacy_activation_marker_is_shown_as_inactive_and_can_be_cleared(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $plugin = 'LegacyMarkerUiTest' . bin2hex(random_bytes(3));
        $directory = base_path('plugins/' . $plugin);

        File::ensureDirectoryExists($directory);
        File::put($directory . '/plugin.json', json_encode([
            'name' => $plugin,
            'version' => '1.0.0',
            'type' => 'plugin',
        ]));
        File::put($directory . '/enabled.flag', '');

        Artisan::shouldReceive('call')->once()->with('config:clear')->andReturn(0);
        Artisan::shouldReceive('call')->once()->with('route:clear')->andReturn(0);
        Artisan::shouldReceive('call')->once()->with('view:clear')->andReturn(0);

        try {
            $this->actingAs($admin)
                ->get(route('admin.plugins.index'))
                ->assertOk()
                ->assertSee('Legacy activation marker')
                ->assertSee('Clear legacy activation marker')
                ->assertDontSee('>Enabled</span>', false);

            $this->actingAs($admin)
                ->post(route('admin.plugins.toggle', $plugin))
                ->assertRedirect();

            self::assertFileDoesNotExist($directory . '/enabled.flag');
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function test_admin_can_configure_a_private_sqlite_database_for_an_application_plugin(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $plugin = 'AdminPluginDbTest' . bin2hex(random_bytes(3));
        $directory = base_path('plugins/' . $plugin);
        $databasePath = storage_path('app/private/plugin-databases/' . $plugin . '.sqlite');

        File::ensureDirectoryExists($directory);
        File::put($directory . '/plugin.json', json_encode([
            'name' => $plugin,
            'version' => '1.0.0',
            'type' => 'plugin',
        ]));

        try {
            $this->actingAs($admin)
                ->post(route('admin.plugins.database', $plugin), ['driver' => 'sqlite'])
                ->assertRedirect()
                ->assertSessionHas('success');

            self::assertFileDoesNotExist($databasePath, 'The isolated runtime, not Core, must create the SQLite database file.');
            $this->assertDatabaseHas('plugin_database_connections', [
                'plugin_name' => $plugin,
                'driver' => 'sqlite',
                'verified_at' => null,
            ]);

            $this->actingAs($admin)
                ->get(route('admin.plugins.index'))
                ->assertOk()
                ->assertSee('Dedicated database')
                ->assertSee('Configured');
        } finally {
            File::deleteDirectory($directory);
            foreach ([$databasePath, $databasePath . '-wal', $databasePath . '-shm'] as $file) {
                if (File::exists($file)) {
                    File::delete($file);
                }
            }
        }
    }

    public function test_application_plugin_cannot_be_enabled_before_isolation_is_ready(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $plugin = 'BlockedAppPluginTest' . bin2hex(random_bytes(3));
        $directory = base_path('plugins/' . $plugin);

        File::ensureDirectoryExists($directory);
        File::put($directory . '/plugin.json', json_encode([
            'name' => $plugin,
            'version' => '1.0.0',
            'type' => 'plugin',
        ]));

        try {
            $this->actingAs($admin)
                ->post(route('admin.plugins.toggle', $plugin))
                ->assertStatus(409)
                ->assertSee('dedicated database must be configured');

            self::assertFileDoesNotExist($directory . '/enabled.flag');
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function test_configured_database_does_not_enable_plugin_without_isolated_runtime(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $plugin = 'RuntimeBlockedTest' . bin2hex(random_bytes(3));
        $directory = base_path('plugins/' . $plugin);
        $databasePath = storage_path('app/private/plugin-databases/' . $plugin . '.sqlite');

        File::ensureDirectoryExists($directory);
        File::put($directory . '/plugin.json', json_encode([
            'name' => $plugin,
            'version' => '1.0.0',
            'type' => 'plugin',
        ]));

        try {
            app(\App\Services\Plugins\PluginDatabaseManager::class)->configureSqlite($plugin);

            $this->actingAs($admin)
                ->post(route('admin.plugins.toggle', $plugin))
                ->assertStatus(409)
                ->assertSee('isolated plugin runtime is not implemented');

            self::assertFileDoesNotExist($directory . '/enabled.flag');
        } finally {
            File::deleteDirectory($directory);
            foreach ([$databasePath, $databasePath . '-wal', $databasePath . '-shm'] as $file) {
                if (File::exists($file)) {
                    File::delete($file);
                }
            }
        }
    }

    public function test_admin_can_disable_a_legacy_application_plugin(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $plugin = 'LegacyDisableTest' . bin2hex(random_bytes(3));
        $directory = base_path('plugins/' . $plugin);

        File::ensureDirectoryExists($directory);
        File::put($directory . '/plugin.json', json_encode([
            'name' => $plugin,
            'type' => 'plugin',
        ]));
        File::put($directory . '/enabled.flag', '');

        Artisan::shouldReceive('call')->once()->with('config:clear')->andReturn(0);
        Artisan::shouldReceive('call')->once()->with('route:clear')->andReturn(0);
        Artisan::shouldReceive('call')->once()->with('view:clear')->andReturn(0);

        try {
            $this->actingAs($admin)
                ->post(route('admin.plugins.toggle', $plugin))
                ->assertRedirect();

            self::assertFileDoesNotExist($directory . '/enabled.flag');
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function test_legacy_theme_package_cannot_be_enabled_as_a_plugin(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $plugin = 'TogglePluginTest' . bin2hex(random_bytes(3));
        $directory = base_path('plugins/' . $plugin);

        File::ensureDirectoryExists($directory);
        File::put($directory . '/plugin.json', json_encode([
            'name' => $plugin,
            'type' => 'theme',
        ]));

        try {
            $this->actingAs($admin)
                ->post(route('admin.plugins.toggle', $plugin))
                ->assertStatus(409);

            self::assertFileDoesNotExist($directory . '/enabled.flag');
        } finally {
            File::deleteDirectory($directory);
        }
    }


    public function test_plugin_upload_does_not_run_migrations_on_the_core_connection(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $temporaryDirectory = sys_get_temp_dir() . '/yvsou-plugin-upload-' . bin2hex(random_bytes(6));
        File::ensureDirectoryExists($temporaryDirectory);
        $archivePath = $temporaryDirectory . '/isolated-plugin.zip';
        $plugin = 'IsolatedUploadTest' . bin2hex(random_bytes(3));

        $zip = new ZipArchive();
        self::assertSame(true, $zip->open($archivePath, ZipArchive::CREATE));
        $zip->addFromString($plugin . '/plugin.json', json_encode([
            'name' => $plugin,
            'version' => '1.0.0',
            'type' => 'plugin',
        ]));
        $zip->addFromString($plugin . '/database/migrations/2026_01_01_000000_create_plugin_table.php', '<?php // migration fixture');
        $zip->close();

        Artisan::shouldReceive('call')->once()->with('config:clear')->andReturn(0);
        Artisan::shouldReceive('call')->once()->with('route:clear')->andReturn(0);
        Artisan::shouldReceive('call')->once()->with('view:clear')->andReturn(0);
        Artisan::shouldReceive('call')->never()->with('migrate', \Mockery::any());

        try {
            $this->actingAs($admin)
                ->from(route('admin.plugins.index'))
                ->post(route('admin.plugins.upload'), [
                    'plugin_zip' => new UploadedFile($archivePath, 'isolated-plugin.zip', 'application/zip', null, true),
                ])
                ->assertRedirect(route('admin.plugins.index'))
                ->assertSessionHas('success');

            self::assertFileExists(base_path('plugins/' . $plugin . '/database/migrations/2026_01_01_000000_create_plugin_table.php'));
            self::assertFileDoesNotExist(base_path('plugins/' . $plugin . '/enabled.flag'));
        } finally {
            File::deleteDirectory(base_path('plugins/' . $plugin));
            File::deleteDirectory($temporaryDirectory);
        }
    }

    public function test_plugin_upload_recovers_old_owned_staging_directories(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $temporaryDirectory = sys_get_temp_dir() . '/yvsou-plugin-upload-' . bin2hex(random_bytes(6));
        File::ensureDirectoryExists($temporaryDirectory);
        $archivePath = $temporaryDirectory . '/recovery-plugin.zip';
        $plugin = 'StagingRecoveryTest' . bin2hex(random_bytes(3));
        $staleStage = base_path('plugins/.install-' . bin2hex(random_bytes(16)));

        File::ensureDirectoryExists($staleStage . '/partial/nested');
        File::put($staleStage . '/partial/nested/unfinished.txt', 'interrupted extraction');
        touch($staleStage, time() - 172800);

        $zip = new ZipArchive();
        self::assertSame(true, $zip->open($archivePath, ZipArchive::CREATE));
        $zip->addFromString($plugin . '/plugin.json', json_encode([
            'name' => $plugin,
            'version' => '1.0.0',
            'type' => 'plugin',
        ]));
        $zip->close();

        Artisan::shouldReceive('call')->once()->with('config:clear')->andReturn(0);
        Artisan::shouldReceive('call')->once()->with('route:clear')->andReturn(0);
        Artisan::shouldReceive('call')->once()->with('view:clear')->andReturn(0);

        try {
            $this->actingAs($admin)
                ->from(route('admin.plugins.index'))
                ->post(route('admin.plugins.upload'), [
                    'plugin_zip' => new UploadedFile($archivePath, 'recovery-plugin.zip', 'application/zip', null, true),
                ])
                ->assertRedirect(route('admin.plugins.index'))
                ->assertSessionHas('success');

            self::assertDirectoryDoesNotExist($staleStage);
            self::assertFileExists(base_path('plugins/' . $plugin . '/plugin.json'));
        } finally {
            File::deleteDirectory($staleStage);
            File::deleteDirectory(base_path('plugins/' . $plugin));
            File::deleteDirectory($temporaryDirectory);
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


    public function test_plugin_upload_accepts_an_explicit_root_directory_entry(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $temporaryDirectory = sys_get_temp_dir() . '/yvsou-plugin-upload-' . bin2hex(random_bytes(6));
        File::ensureDirectoryExists($temporaryDirectory);
        $archivePath = $temporaryDirectory . '/root-entry.zip';
        $plugin = 'RootEntryTest' . bin2hex(random_bytes(3));

        $zip = new ZipArchive();
        self::assertSame(true, $zip->open($archivePath, ZipArchive::CREATE));
        $zip->addEmptyDir($plugin);
        $zip->addFromString($plugin . '/plugin.json', json_encode([
            'name' => $plugin,
            'version' => '1.0.0',
            'type' => 'plugin',
        ]));
        $zip->close();

        Artisan::shouldReceive('call')->once()->with('config:clear')->andReturn(0);
        Artisan::shouldReceive('call')->once()->with('route:clear')->andReturn(0);
        Artisan::shouldReceive('call')->once()->with('view:clear')->andReturn(0);

        try {
            $this->actingAs($admin)
                ->from(route('admin.plugins.index'))
                ->post(route('admin.plugins.upload'), [
                    'plugin_zip' => new UploadedFile($archivePath, 'root-entry.zip', 'application/zip', null, true),
                ])
                ->assertRedirect(route('admin.plugins.index'))
                ->assertSessionHas('success');

            self::assertFileExists(base_path('plugins/' . $plugin . '/plugin.json'));
            self::assertDatabaseHas('plugin_runtime_deployments', [
                'plugin_name' => $plugin,
                'desired_state' => 'disabled',
            ]);
        } finally {
            File::deleteDirectory(base_path('plugins/' . $plugin));
            File::deleteDirectory($temporaryDirectory);
        }
    }

    public function test_plugin_upload_rejects_manifest_identity_mismatch(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $temporaryDirectory = sys_get_temp_dir() . '/yvsou-plugin-upload-' . bin2hex(random_bytes(6));
        File::ensureDirectoryExists($temporaryDirectory);
        $archivePath = $temporaryDirectory . '/mismatched-plugin.zip';
        $plugin = 'ManifestMismatchTest' . bin2hex(random_bytes(3));

        $zip = new ZipArchive();
        self::assertSame(true, $zip->open($archivePath, ZipArchive::CREATE));
        $zip->addFromString($plugin . '/plugin.json', json_encode([
            'name' => 'DifferentPlugin',
            'version' => '1.0.0',
            'type' => 'plugin',
        ]));
        $zip->close();

        try {
            $this->actingAs($admin)
                ->from(route('admin.plugins.index'))
                ->post(route('admin.plugins.upload'), [
                    'plugin_zip' => new UploadedFile($archivePath, 'mismatched-plugin.zip', 'application/zip', null, true),
                ])
                ->assertRedirect(route('admin.plugins.index'))
                ->assertSessionHasErrors('plugin_zip');

            self::assertDirectoryDoesNotExist(base_path('plugins/' . $plugin));
            self::assertDatabaseMissing('plugin_runtime_deployments', ['plugin_name' => $plugin]);
        } finally {
            File::deleteDirectory(base_path('plugins/' . $plugin));
            File::deleteDirectory($temporaryDirectory);
        }
    }


    public function test_preserved_database_configuration_for_removed_plugin_is_visible(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $plugin = 'OrphanedDatabaseTest' . bin2hex(random_bytes(3));
        $directory = base_path('plugins/' . $plugin);

        File::ensureDirectoryExists($directory);
        File::put($directory . '/plugin.json', json_encode([
            'name' => $plugin,
            'version' => '1.0.0',
            'type' => 'plugin',
        ]));

        try {
            app(\App\Services\Plugins\PluginDatabaseManager::class)->configureSqlite($plugin);

            $this->actingAs($admin)
                ->delete(route('admin.plugins.destroy', $plugin))
                ->assertRedirect();

            $firstGeneration = (int) \Illuminate\Support\Facades\DB::table('plugin_runtime_deployments')
                ->where('plugin_name', $plugin)
                ->value('generation');

            // Retrying after the package directory is already gone must reconcile
            // state successfully rather than strand an interrupted uninstall.
            $this->actingAs($admin)
                ->delete(route('admin.plugins.destroy', $plugin))
                ->assertRedirect();

            self::assertSame(
                $firstGeneration + 1,
                (int) \Illuminate\Support\Facades\DB::table('plugin_runtime_deployments')
                    ->where('plugin_name', $plugin)
                    ->value('generation')
            );
            self::assertFalse(app(\App\Services\Plugins\PluginDatabaseManager::class)->isConfigured($plugin));

            $this->actingAs($admin)
                ->get(route('admin.plugins.index'))
                ->assertOk()
                ->assertSee('Preserved database configurations')
                ->assertSee($plugin)
                ->assertSee('Plugin-owned database files and data are preserved')
                ->assertSee('Credentials require administrator reconfirmation');
        } finally {
            File::deleteDirectory($directory);
            \Illuminate\Support\Facades\DB::table('plugin_database_connections')->where('plugin_name', $plugin)->delete();
            \Illuminate\Support\Facades\DB::table('plugin_runtime_deployments')->where('plugin_name', $plugin)->delete();
        }
    }


    public function test_plugin_upload_rejects_a_packaged_legacy_activation_marker(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $temporaryDirectory = sys_get_temp_dir() . '/yvsou-plugin-upload-' . bin2hex(random_bytes(6));
        File::ensureDirectoryExists($temporaryDirectory);
        $archivePath = $temporaryDirectory . '/activation-marker.zip';
        $plugin = 'PackagedMarkerTest' . bin2hex(random_bytes(3));

        $zip = new ZipArchive();
        self::assertSame(true, $zip->open($archivePath, ZipArchive::CREATE));
        $zip->addFromString($plugin . '/plugin.json', json_encode([
            'name' => $plugin,
            'version' => '1.0.0',
            'type' => 'plugin',
        ]));
        $zip->addFromString($plugin . '/enabled.flag', '');
        $zip->close();

        try {
            $this->actingAs($admin)
                ->from(route('admin.plugins.index'))
                ->post(route('admin.plugins.upload'), [
                    'plugin_zip' => new UploadedFile($archivePath, 'activation-marker.zip', 'application/zip', null, true),
                ])
                ->assertRedirect(route('admin.plugins.index'))
                ->assertSessionHasErrors('plugin_zip');

            self::assertDirectoryDoesNotExist(base_path('plugins/' . $plugin));
            self::assertDatabaseMissing('plugin_runtime_deployments', ['plugin_name' => $plugin]);
        } finally {
            File::deleteDirectory(base_path('plugins/' . $plugin));
            File::deleteDirectory($temporaryDirectory);
        }
    }


    public function test_admin_can_save_runtime_driver_preference_without_creating_or_activating_instance(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $plugin = 'RuntimePreferenceTest' . bin2hex(random_bytes(3));
        $directory = base_path('plugins/' . $plugin);

        File::ensureDirectoryExists($directory);
        File::put($directory . '/plugin.json', json_encode([
            'name' => $plugin,
            'version' => '1.0.0',
            'type' => 'plugin',
        ]));

        try {
            $this->actingAs($admin)
                ->post(route('admin.plugins.runtime', $plugin), ['driver' => 'process'])
                ->assertRedirect()
                ->assertSessionHas('success');

            $this->assertDatabaseHas('plugin_runtime_deployments', [
                'plugin_name' => $plugin,
                'requested_driver' => 'process',
                'desired_state' => 'disabled',
                'observed_state' => 'unknown',
                'generation' => 1,
            ]);

            self::assertFileDoesNotExist($directory . '/enabled.flag');

            $this->actingAs($admin)
                ->get(route('admin.plugins.index'))
                ->assertOk()
                ->assertSee('Runtime preference')
                ->assertSee('Lightweight Linux process (systemd)')
                ->assertSee('Instance status: unavailable');
        } finally {
            File::deleteDirectory($directory);
            \\Illuminate\\Support\\Facades\\DB::table('plugin_runtime_deployments')->where('plugin_name', $plugin)->delete();
        }
    }

    public function test_runtime_driver_preference_rejects_unsupported_driver(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $plugin = 'InvalidRuntimePreference' . bin2hex(random_bytes(3));
        $directory = base_path('plugins/' . $plugin);

        File::ensureDirectoryExists($directory);
        File::put($directory . '/plugin.json', json_encode([
            'name' => $plugin,
            'version' => '1.0.0',
            'type' => 'plugin',
        ]));

        try {
            $this->actingAs($admin)
                ->from(route('admin.plugins.index'))
                ->post(route('admin.plugins.runtime', $plugin), ['driver' => 'arbitrary-command'])
                ->assertRedirect(route('admin.plugins.index'))
                ->assertSessionHasErrors('driver');

            $this->assertDatabaseMissing('plugin_runtime_deployments', [
                'plugin_name' => $plugin,
            ]);
        } finally {
            File::deleteDirectory($directory);
        }
    }

}
