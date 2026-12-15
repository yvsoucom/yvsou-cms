<?php
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class InstallerWizardTest extends TestCase
{
    private ?string $originalEnv = null;
    private string $databasePath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalEnv = File::get(base_path('.env'));
        $this->databasePath = storage_path('sqlite/yvsou_ci.sqlite');

        File::ensureDirectoryExists(dirname($this->databasePath));
        File::delete(storage_path('installed.lock'));
        File::delete($this->databasePath);
    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        if ($this->originalEnv !== null) {
            File::put(base_path('.env'), $this->originalEnv);
        }

        File::delete(storage_path('installed.lock'));
        File::delete($this->databasePath);
        File::delete(base_path('bootstrap/cache/config.php'));
        File::delete(base_path('bootstrap/cache/routes-v7.php'));

        parent::tearDown();
    }

    public function test_a_user_can_complete_the_real_web_installation_wizard(): void
    {
        $this->get('/install/')->assertOk();

        $this->from('/install/')
            ->post('/install/set-locale', ['locale' => 'en'])
            ->assertRedirect('/install/');

        $this->get('/install/envForm')->assertOk();

        $this->post('/install/saveEnv', [
            'app_name' => 'YVSOU CI Installer',
            'app_url' => 'http://127.0.0.1:8000',
            'db_connection' => 'sqlite',
            'db_database' => 'yvsou_ci.sqlite',
            'default_lang' => 'en',
            'lang_set' => ['en', 'zh', 'ja', 'fr'],
            'is_adminsp' => '1',
            'is_blockbot' => '0',
            'websocket_enabled' => '0',
        ])->assertOk()->assertViewIs('install.step2');

        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame($this->databasePath, config('database.connections.sqlite.database'));
        $this->assertFileExists($this->databasePath);
        $this->assertNotEmpty(config('app.key'));

        $this->get('/install/migrate')->assertOk();
        $this->postJson('/install/run-migrate')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('redirect', route('install.step3'));

        $this->assertTrue(Schema::hasTable('users'));

        $this->get('/install/step3')->assertOk();
        $this->post('/install/saveAdmin', [
            'name' => 'YVSOU CI Administrator',
            'email' => 'ci-admin@example.test',
            'password' => 'CI-only-Temporary-Password-2026!',
        ])->assertRedirect(route('install.done'));

        $this->get('/install/done')->assertOk();

        $this->assertDatabaseHas('users', [
            'name' => 'YVSOU CI Administrator',
            'email' => 'ci-admin@example.test',
            'role' => 'admin',
        ]);
        $this->assertFileExists(storage_path('installed.lock'));

        $savedEnvironment = File::get(base_path('.env'));
        $this->assertStringContainsString('APP_NAME="YVSOU CI Installer"', $savedEnvironment);
        $this->assertStringContainsString('APP_LOCALE=en', $savedEnvironment);
        $this->assertStringContainsString('LANGUAGESET=en,zh,ja,fr', $savedEnvironment);
    }
}
