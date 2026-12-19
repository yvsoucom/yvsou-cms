<?php
// SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Controllers\InstallController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

final class InstallerRecoveryTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        @unlink(storage_path('installed.lock'));
        parent::tearDown();
    }

    #[Test]
    public function environment_setup_screen_exposes_database_modes_and_accessible_configuration_sections(): void
    {
        @unlink(storage_path('installed.lock'));

        $response = $this->get('/install/envForm');

        $response->assertOk()
            ->assertSee('id="general-settings-title"', false)
            ->assertSee('id="database-settings-title"', false)
            ->assertSee('id="optional-settings-title"', false)
            ->assertSee('name="deployment_mode"', false)
            ->assertSee('value="web"', false)
            ->assertSee('value="headless"', false)
            ->assertSee('value="both"', false)
            ->assertSee('value="mysql"', false)
            ->assertSee('value="pgsql"', false)
            ->assertSee('value="sqlite"', false)
            ->assertSee('id="sqlite-help"', false)
            ->assertSee('id="db_connection"', false)
            ->assertSee('id="lang_set"', false)
            ->assertSee('name="_token"', false);
    }

    #[Test]
    public function environment_setup_screen_restores_old_database_and_language_selections(): void
    {
        @unlink(storage_path('installed.lock'));

        $response = $this->withSession([
            '_old_input' => [
                'app_name' => 'Example CMS',
                'app_url' => 'https://example.test',
                'deployment_mode' => 'headless',
                'db_connection' => 'pgsql',
                'db_database' => 'example_db',
                'db_host' => 'db.example.test',
                'db_port' => '5432',
                'db_username' => 'example_user',
                'default_lang' => 'zh',
                'lang_set' => ['en', 'zh', 'ja'],
                'is_blockbot' => '1',
            ],
        ])->get('/install/envForm');

        $response->assertOk()
            ->assertSee('value="Example CMS"', false)
            ->assertSee('value="https://example.test"', false)
            ->assertSee('value="headless" selected', false)
            ->assertSee('value="pgsql" selected', false)
            ->assertSee('value="example_db"', false)
            ->assertSee('value="db.example.test"', false)
            ->assertSee('value="5432"', false)
            ->assertSee('value="zh" selected', false)
            ->assertSee('value="ja" selected', false)
            ->assertSee('id="is_blockbot" value="1" checked', false);
    }

    #[Test]
    public function migration_screen_posts_with_csrf_and_exposes_accessible_retry_and_status_feedback(): void
    {
        @unlink(storage_path('installed.lock'));

        $response = $this->get('/install/migrate');

        $response->assertOk()
            ->assertSee('name="csrf-token"', false)
            ->assertSee('id="status"', false)
            ->assertSee('role="status"', false)
            ->assertSee('aria-live="polite"', false)
            ->assertSee('id="retry-migration"', false)
            ->assertSee("method: 'POST'", false)
            ->assertSee("'X-CSRF-TOKEN': csrfToken", false)
            ->assertSee('window.location.assign(data.redirect)', false)
            ->assertSee('id="migration-error"', false);
    }

    #[Test]
    public function migration_command_failure_returns_a_safe_error_without_raw_output(): void
    {
        @unlink(storage_path('installed.lock'));

        Artisan::shouldReceive('call')
            ->once()
            ->with('migrate', [
                '--path' => 'database/migrations',
                '--force' => true,
                '--step' => true,
            ])
            ->andReturn(1);
        Artisan::shouldReceive('output')
            ->once()
            ->andReturn('SQLSTATE failure: password=do-not-disclose; internal_table=users');

        $response = $this->postJson('/install/run-migrate');

        $response->assertStatus(500)
            ->assertJson([
                'success' => false,
                'message' => 'Database migration failed. Review the application log for details.',
            ])
            ->assertJsonMissingPath('output');

        self::assertStringNotContainsString('do-not-disclose', $response->getContent());
        self::assertFileDoesNotExist(storage_path('installed.lock'));
    }

    #[Test]
    public function migration_exception_returns_a_safe_error_without_exception_details(): void
    {
        @unlink(storage_path('installed.lock'));

        Artisan::shouldReceive('call')
            ->once()
            ->with('migrate', [
                '--path' => 'database/migrations',
                '--force' => true,
                '--step' => true,
            ])
            ->andThrow(new RuntimeException('Connection password=do-not-disclose'));

        $response = $this->postJson('/install/run-migrate');

        $response->assertStatus(500)
            ->assertJson([
                'success' => false,
                'message' => 'Database migration failed. Review the application log for details.',
            ]);

        self::assertStringNotContainsString('do-not-disclose', $response->getContent());
        self::assertFileDoesNotExist(storage_path('installed.lock'));
    }

    #[Test]
    public function failed_migrations_do_not_allow_installation_completion_or_write_a_marker(): void
    {
        @unlink(storage_path('installed.lock'));
        User::factory()->create(['role' => 'admin']);

        Artisan::shouldReceive('call')
            ->once()
            ->with('migrate', ['--force' => true])
            ->andReturn(1);
        Artisan::shouldReceive('output')
            ->once()
            ->andReturn('partial migration failure');

        $this->withSession(['installer.admin_verified' => true])
            ->post('/install/done')
            ->assertServerError();

        self::assertFileDoesNotExist(storage_path('installed.lock'));
    }

    #[Test]
    public function a_failed_migration_can_be_retried_and_completed_without_reinstalling(): void
    {
        @unlink(storage_path('installed.lock'));

        Artisan::shouldReceive('call')
            ->once()
            ->with('migrate', [
                '--path' => 'database/migrations',
                '--force' => true,
                '--step' => true,
            ])
            ->andReturn(1);
        Artisan::shouldReceive('output')
            ->once()
            ->andReturn('temporary database outage');

        $this->postJson('/install/run-migrate')->assertStatus(500);

        Artisan::shouldReceive('call')
            ->once()
            ->with('migrate', [
                '--path' => 'database/migrations',
                '--force' => true,
                '--step' => true,
            ])
            ->andReturn(0);
        Artisan::shouldReceive('output')
            ->once()
            ->andReturn('Migration completed');
        Artisan::shouldReceive('call')->once()->with('config:clear')->andReturn(0);
        Artisan::shouldReceive('call')->once()->with('cache:clear')->andReturn(0);

        $this->postJson('/install/run-migrate')
            ->assertOk()
            ->assertJson([
                'success' => true,
                'redirect' => route('install.step3'),
            ]);

        self::assertFileDoesNotExist(storage_path('installed.lock'));
    }

    #[Test]
    public function administrator_setup_screen_has_accessible_password_confirmation_and_strength_guidance(): void
    {
        @unlink(storage_path('installed.lock'));

        $response = $this->get('/install/step3');

        $response->assertOk()
            ->assertSee('id="admin-setup-form"', false)
            ->assertSee('id="admin-password"', false)
            ->assertSee('id="admin-password-confirmation"', false)
            ->assertSee('minlength="12"', false)
            ->assertSee('role="progressbar"', false)
            ->assertSee('aria-live="polite"', false)
            ->assertSee('data-toggle-password', false)
            ->assertSee('name="_token"', false);
    }

    #[Test]
    public function administrator_creation_requires_a_matching_confirmed_password(): void
    {
        @unlink(storage_path('installed.lock'));

        $response = $this->from('/install/step3')->post('/install/saveAdmin', [
            'name' => 'Initial Admin',
            'email' => 'admin@example.test',
            'password' => 'VeryStrongPassword123!',
            'password_confirmation' => 'DifferentPassword123!',
        ]);

        $response->assertRedirect('/install/step3')
            ->assertSessionHasErrors('password');
        self::assertDatabaseMissing('users', ['email' => 'admin@example.test']);
    }

    #[Test]
    public function administrator_can_be_created_with_a_confirmed_password(): void
    {
        @unlink(storage_path('installed.lock'));

        $password = 'VeryStrongPassword123!';
        $response = $this->post('/install/saveAdmin', [
            'name' => 'Initial Admin',
            'email' => 'admin@example.test',
            'password' => $password,
            'password_confirmation' => $password,
        ]);

        $response->assertRedirect(route('install.done'));
        $admin = User::query()->where('email', 'admin@example.test')->firstOrFail();
        self::assertSame('admin', $admin->role);
        self::assertTrue(\Illuminate\Support\Facades\Hash::check($password, $admin->password));
    }

    #[Test]
    public function administrator_creation_retry_with_the_same_credentials_does_not_duplicate_the_account(): void
    {
        @unlink(storage_path('installed.lock'));

        $password = 'VeryStrongPassword123!';
        User::factory()->create([
            'name' => 'Initial Admin',
            'email' => 'admin@example.test',
            'password' => \Illuminate\Support\Facades\Hash::make($password),
            'role' => 'admin',
        ]);

        $response = $this->post('/install/saveAdmin', [
            'name' => 'Initial Admin',
            'email' => 'admin@example.test',
            'password' => $password,
            'password_confirmation' => $password,
        ]);

        $response->assertRedirect(route('install.done'));
        self::assertSame(1, User::query()->where('role', 'admin')->count());

        // The verified session from the credential check is required to finalize.
        $this->get('/install/done')->assertOk()->assertViewIs('install.finalizing');
        $this->post('/install/done')->assertOk()->assertViewIs('install.done');
        self::assertFileExists(storage_path('installed.lock'));
    }

    #[Test]
    public function administrator_creation_cannot_replace_an_existing_admin_account(): void
    {
        @unlink(storage_path('installed.lock'));

        User::factory()->create([
            'email' => 'owner@example.test',
            'role' => 'admin',
        ]);

        $response = $this->post('/install/saveAdmin', [
            'name' => 'Replacement Admin',
            'email' => 'replacement@example.test',
            'password' => 'VeryStrongPassword123!',
            'password_confirmation' => 'VeryStrongPassword123!',
        ]);

        $response->assertStatus(409);
        self::assertSame(1, User::query()->where('role', 'admin')->count());
        self::assertDatabaseMissing('users', ['email' => 'replacement@example.test']);
    }

    #[Test]
    public function recovery_rejects_wrong_email_or_password_without_granting_completion_access(): void
    {
        @unlink(storage_path('installed.lock'));

        User::factory()->create([
            'email' => 'owner@example.test',
            'password' => \Illuminate\Support\Facades\Hash::make('CorrectOwnerPassword123!'),
            'role' => 'admin',
        ]);

        $this->post('/install/saveAdmin', [
            'name' => 'Owner',
            'email' => 'owner@example.test',
            'password' => 'WrongOwnerPassword123!',
            'password_confirmation' => 'WrongOwnerPassword123!',
        ])->assertStatus(409)
            ->assertSessionMissing('installer.admin_verified');

        $this->post('/install/saveAdmin', [
            'name' => 'Owner',
            'email' => 'another@example.test',
            'password' => 'CorrectOwnerPassword123!',
            'password_confirmation' => 'CorrectOwnerPassword123!',
        ])->assertStatus(409)
            ->assertSessionMissing('installer.admin_verified');

        $this->get('/install/done')->assertRedirect('/');
        self::assertFileDoesNotExist(storage_path('installed.lock'));
        self::assertSame(1, User::query()->where('role', 'admin')->count());
    }

    #[Test]
    public function an_installed_marker_blocks_all_installer_recovery_routes(): void
    {
        User::factory()->create([
            'email' => 'owner@example.test',
            'role' => 'admin',
        ]);
        file_put_contents(storage_path('installed.lock'), now()->toIso8601String());

        $this->get('/install/')->assertRedirect('/');
        $this->get('/install/step3')->assertRedirect('/');
        $this->post('/install/saveAdmin', [
            'name' => 'Owner',
            'email' => 'owner@example.test',
            'password' => 'AnyPassword123!',
            'password_confirmation' => 'AnyPassword123!',
        ])->assertRedirect('/');
        $this->get('/install/done')->assertRedirect('/');
    }

    #[Test]
    public function an_existing_admin_exposes_only_the_credential_verified_recovery_screen(): void
    {
        @unlink(storage_path('installed.lock'));

        User::factory()->create([
            'email' => 'owner@example.test',
            'role' => 'admin',
        ]);

        $this->get('/install/step3')->assertOk();
        $this->get('/install/envForm')->assertRedirect('/');
        $this->post('/install/saveAdmin', [
            'name' => 'Replacement Admin',
            'email' => 'replacement@example.test',
            'password' => 'VeryStrongPassword123!',
            'password_confirmation' => 'VeryStrongPassword123!',
        ])->assertStatus(409);

        self::assertSame(1, User::query()->where('role', 'admin')->count());
    }


    #[Test]
    public function sqlite_database_names_cannot_escape_the_storage_directory_or_modify_environment(): void
    {
        @unlink(storage_path('installed.lock'));

        $environmentPath = base_path('.env');
        $originalEnvironment = file_get_contents($environmentPath);
        self::assertIsString($originalEnvironment);

        $response = $this->from('/install/envForm')->post('/install/saveEnv', [
            'app_name' => 'Installer Path Test',
            'app_url' => 'https://example.test',
            'db_connection' => 'sqlite',
            'db_database' => '../outside.sqlite',
            'deployment_mode' => 'both',
        ]);

        $response->assertRedirect('/install/envForm')
            ->assertSessionHasErrors('db_database');

        self::assertSame($originalEnvironment, file_get_contents($environmentPath));
        self::assertFileDoesNotExist(storage_path('outside.sqlite'));
    }

    #[Test]
    public function sqlite_environment_configuration_is_prepared_without_creating_the_database_file(): void
    {
        $databaseName = 'installer-atomic-test.sqlite';
        $databasePath = storage_path('sqlite/' . $databaseName);
        @unlink($databasePath);

        $originalEnvironment = file_get_contents(base_path('.env'));
        self::assertIsString($originalEnvironment);

        $environmentInput = preg_replace('/^APP_NAME=.*$/m', 'APP_NAME="Retry Attempt"', $originalEnvironment)
            . PHP_EOL . 'CMS_DEPLOYMENT_MODE=headless' . PHP_EOL;

        $controller = app(InstallController::class);
        $method = new \ReflectionMethod(InstallController::class, 'updateEnvDatabaseEngine');
        $environment = $method->invoke($controller, 'sqlite', [
            'DB_DATABASE' => $databaseName,
        ], $environmentInput);

        self::assertStringContainsString('DB_CONNECTION="sqlite"', $environment);
        self::assertStringContainsString('DB_DATABASE="' . $databasePath . '"', $environment);
        self::assertStringContainsString('APP_NAME="Retry Attempt"', $environment);
        self::assertStringContainsString('CMS_DEPLOYMENT_MODE=headless', $environment);
        self::assertStringContainsString('APP_URL=' . (preg_match('/^APP_URL=.*$/m', $originalEnvironment, $matches) ? substr($matches[0], 8) : ''), $environment);
        self::assertStringNotContainsString('DB_CONNECTION=mysql', $environment);
        self::assertStringNotContainsString('DB_CONNECTION=pgsql', $environment);
        self::assertFileDoesNotExist($databasePath);
    }

    #[Test]
    public function environment_configuration_writer_replaces_the_file_with_complete_content(): void
    {
        $environmentPath = base_path('.env');
        $originalEnvironment = file_get_contents($environmentPath);
        self::assertIsString($originalEnvironment);

        $replacement = $originalEnvironment . PHP_EOL . '# installer-atomic-write-test' . PHP_EOL;
        $controller = app(InstallController::class);
        $method = new \ReflectionMethod(InstallController::class, 'writeEnvAtomically');

        try {
            $method->invoke($controller, $replacement);
            self::assertSame($replacement, file_get_contents($environmentPath));
        } finally {
            file_put_contents($environmentPath, $originalEnvironment, LOCK_EX);
        }
    }

}
