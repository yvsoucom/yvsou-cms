<?php
// SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

declare(strict_types=1);

namespace Tests\Feature;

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

        $this->get('/install/done')->assertServerError();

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
}
