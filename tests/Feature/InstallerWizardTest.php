<?php
// SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('installer')]
class InstallerWizardTest extends TestCase
{
    private ?string $originalEnv = null;
    private ?string $databasePath = null;
    private string $databaseDriver = 'sqlite';
    private array $originalProcessEnvironment = [];
    private array $originalEnvSuperglobal = [];
    private array $originalServerSuperglobal = [];
    private array $originalConfig = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalProcessEnvironment = getenv();
        $this->originalEnvSuperglobal = $_ENV;
        $this->originalServerSuperglobal = $_SERVER;
        $this->originalConfig = config()->all();
        $this->originalEnv = File::get(base_path('.env'));
        preg_match('/^APP_KEY=(.*)$/m', $this->originalEnv, $keyMatch);
        $bootstrapKey = trim($keyMatch[1] ?? '');
        if ($bootstrapKey === '') {
            throw new \RuntimeException('A bootstrap APP_KEY is required for the installer session.');
        }

        $installerEnvironment = File::get(base_path('env.example'));
        $installerEnvironment = preg_replace('/^APP_KEY=.*$/m', 'APP_KEY=' . $bootstrapKey, $installerEnvironment, 1);
        $installerEnvironment = str_replace('APP_ENV=local', 'APP_ENV=testing', $installerEnvironment);
        $installerEnvironment = str_replace('APP_DEBUG=true', 'APP_DEBUG=false', $installerEnvironment);
        $installerEnvironment = str_replace('QUEUE_CONNECTION=database', 'QUEUE_CONNECTION=sync', $installerEnvironment);
        $installerEnvironment = str_replace('BCRYPT_ROUNDS=12', 'BCRYPT_ROUNDS=4', $installerEnvironment);
        File::put(base_path('.env'), $installerEnvironment);

        $this->databaseDriver = (string) env('CI_INSTALLER_DB_CONNECTION', 'sqlite');
        if (!in_array($this->databaseDriver, ['sqlite', 'mysql', 'pgsql'], true)) {
            throw new \RuntimeException('Unsupported CI installer database driver.');
        }

        if ($this->databaseDriver === 'sqlite') {
            $this->databasePath = storage_path('sqlite/yvsou_ci.sqlite');
            File::ensureDirectoryExists(dirname($this->databasePath));
            File::delete($this->databasePath);
        }

        File::delete(storage_path('installed.lock'));
    }

    protected function tearDown(): void
    {
        DB::disconnect($this->databaseDriver);
        if ($this->originalEnv !== null) {
            File::put(base_path('.env'), $this->originalEnv);
        }

        File::delete(storage_path('installed.lock'));
        if ($this->databasePath !== null) {
            File::delete($this->databasePath);
        }
        File::delete(base_path('bootstrap/cache/config.php'));
        File::delete(base_path('bootstrap/cache/routes-v7.php'));

        $currentEnvironment = getenv();
        foreach (array_keys($currentEnvironment) as $key) {
            if (!array_key_exists($key, $this->originalProcessEnvironment)) {
                putenv($key);
            }
        }
        foreach ($this->originalProcessEnvironment as $key => $value) {
            putenv($key . '=' . $value);
        }
        $_ENV = $this->originalEnvSuperglobal;
        $_SERVER = $this->originalServerSuperglobal;
        config($this->originalConfig);

        parent::tearDown();
    }

    public function test_a_user_can_complete_the_real_web_installation_wizard(): void
    {
        $this->get('/install/')->assertOk();

        $this->from('/install/')
            ->post('/install/set-locale', ['locale' => 'en'])
            ->assertRedirect('/install/');

        $this->get('/install/envForm')->assertOk();

        $databaseName = $this->databaseDriver === 'sqlite' ? 'yvsou_ci.sqlite' : 'yvsou_ci';
        $host = (string) env('CI_INSTALLER_DB_HOST', '127.0.0.1');
        $username = $this->databaseDriver === 'mysql' ? 'root' : 'postgres';
        $port = $this->databaseDriver === 'mysql' ? '3306' : '5432';
        $settings = [
            'app_name' => 'YVSOU CI Installer',
            'app_url' => 'http://127.0.0.1:8000',
            'db_connection' => $this->databaseDriver,
            'deployment_mode' => 'headless',
            'db_database' => $databaseName,
            'default_lang' => 'en',
            'lang_set' => ['en', 'zh', 'ja', 'fr'],
            'is_adminsp' => '1',
            'is_blockbot' => '0',
            'websocket_enabled' => '0',
        ];
        if ($this->databaseDriver !== 'sqlite') {
            $settings += [
                'db_host' => $host,
                'db_port' => $port,
                'db_username' => $username,
                'db_password' => (string) env('CI_INSTALLER_DB_PASSWORD', ''),
            ];
        }

        $environmentResponse = $this->post('/install/saveEnv', $settings);
        if ($environmentResponse->getStatusCode() !== 200 && File::exists(storage_path('logs/laravel.log'))) {
            fwrite(STDERR, File::get(storage_path('logs/laravel.log')));
        }
        $environmentResponse->assertOk()->assertViewIs('install.step2');

        $this->assertSame($this->databaseDriver, config('database.default'));
        if ($this->databaseDriver === 'sqlite') {
            $this->assertSame($this->databasePath, config('database.connections.sqlite.database'));
            $this->assertFileExists($this->databasePath);
        } else {
            $this->assertSame($databaseName, config("database.connections.{$this->databaseDriver}.database"));
            $this->assertSame($host, config("database.connections.{$this->databaseDriver}.host"));
            $this->assertSame($username, config("database.connections.{$this->databaseDriver}.username"));
            $this->assertSame((string) env('CI_INSTALLER_DB_PASSWORD', ''), config("database.connections.{$this->databaseDriver}.password"));
        }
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
            'password_confirmation' => 'CI-only-Temporary-Password-2026!',
        ])->assertRedirect(route('install.done'));

        $this->get('/install/done')->assertOk()->assertViewIs('install.finalizing');
        $this->post('/install/done')->assertOk()->assertViewIs('install.done');

        $this->assertDatabaseHas('users', [
            'name' => 'YVSOU CI Administrator',
            'email' => 'ci-admin@example.test',
            'role' => 'admin',
        ]);
        $this->assertFileExists(storage_path('installed.lock'));

        $savedEnvironment = File::get(base_path('.env'));
        $this->assertStringContainsString('APP_NAME="YVSOU CI Installer"', $savedEnvironment);
        $this->assertStringContainsString('CMS_DEPLOYMENT_MODE=headless', $savedEnvironment);
        $this->assertStringContainsString('APP_LOCALE=en', $savedEnvironment);
        $this->assertStringContainsString('LANGUAGESET=en,zh,ja,fr', $savedEnvironment);
    }
}
