<?php
// SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary


declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class InstallerAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        @unlink(storage_path('installed.lock'));
        parent::tearDown();
    }

    #[Test]
    public function installer_routes_remain_available_on_a_fresh_database(): void
    {
        @unlink(storage_path('installed.lock'));

        $this->get('/install/websocket')->assertOk();
    }

    #[Test]
    public function an_existing_admin_account_blocks_reinstallation_without_a_marker_file(): void
    {
        @unlink(storage_path('installed.lock'));
        User::factory()->create(['role' => 'admin']);

        $this->get('/install/websocket')->assertRedirect('/');
    }

    #[Test]
    public function websocket_installer_routes_have_a_session_and_are_blocked_after_admin_creation(): void
    {
        @unlink(storage_path('installed.lock'));
        User::factory()->create(['role' => 'admin']);

        // The websocket installer route is in the web middleware group, so
        // reinstall protection can safely inspect the session and reject it.
        $this->get('/install/websocket')->assertRedirect('/');
    }

    #[Test]
    public function installer_mutation_routes_are_rate_limited(): void
    {
        $routes = app('router')->getRoutes();
        $expected = [
            'install.saveEnv' => '10,1',
            'install.saveAdmin' => '5,1',
            'install.runMigrate' => '10,1',
            'install.websocket.store' => '5,1',
        ];

        foreach ($expected as $name => $limit) {
            $route = $routes->getByName($name);
            self::assertNotNull($route, "Missing installer route {$name}");
            self::assertContains('throttle:' . $limit, $route->middleware());
        }
    }

    #[Test]
    public function an_existing_admin_cannot_complete_installation_without_verifying_credentials(): void
    {
        @unlink(storage_path('installed.lock'));
        User::factory()->create(['role' => 'admin']);

        $this->get('/install/done')->assertRedirect('/');
        self::assertFileDoesNotExist(storage_path('installed.lock'));
    }

    #[Test]
    public function a_verified_administrator_session_can_complete_installation(): void
    {
        @unlink(storage_path('installed.lock'));
        User::factory()->create(['role' => 'admin']);

        $this->withSession(['installer.admin_verified' => true])
            ->get('/install/done')
            ->assertOk();

        self::assertFileExists(storage_path('installed.lock'));
    }
    #[Test]
    public function installation_cannot_be_marked_complete_without_an_admin_account(): void
    {
        @unlink(storage_path('installed.lock'));

        $this->get('/install/done')->assertForbidden();
        self::assertFileDoesNotExist(storage_path('installed.lock'));
    }

    #[Test]
    public function installer_rejects_database_path_traversal_and_environment_line_injection(): void
    {
        @unlink(storage_path('installed.lock'));

        $payload = [
            'app_name' => "YVSOU\nAPP_DEBUG=true",
            'app_url' => 'https://example.com',
            'db_database' => '../.env',
            'db_connection' => 'sqlite',
            'default_lang' => 'en',
            'lang_set' => ['en', 'zh'],
        ];

        $this->post('/install/saveEnv', $payload)
            ->assertSessionHasErrors(['app_name', 'db_database']);

        self::assertFileDoesNotExist(storage_path('installed.lock'));
    }


    #[Test]
    public function completion_screen_shows_web_destinations_only_in_web_mode(): void
    {
        @unlink(storage_path('installed.lock'));
        User::factory()->create(['role' => 'admin']);
        config(['cms.deployment_mode' => 'web']);

        $response = $this->withSession(['installer.admin_verified' => true])->get('/install/done');

        $response->assertOk()
            ->assertSee(__('installer.deployment_web'))
            ->assertSee(route('home'), false)
            ->assertSee(route('login'), false)
            ->assertDontSee('/api/v1/openapi.yaml')
            ->assertSee('/up');
        self::assertFileExists(storage_path('installed.lock'));
    }

    #[Test]
    public function completion_screen_shows_api_destinations_only_in_headless_mode(): void
    {
        @unlink(storage_path('installed.lock'));
        User::factory()->create(['role' => 'admin']);
        config(['cms.deployment_mode' => 'headless']);

        $response = $this->withSession(['installer.admin_verified' => true])->get('/install/done');

        $response->assertOk()
            ->assertSee(__('installer.deployment_headless'))
            ->assertSee('/api/v1/openapi.yaml')
            ->assertSee('/up')
            ->assertDontSee(route('home'), false)
            ->assertDontSee(route('login'), false);
        self::assertFileExists(storage_path('installed.lock'));
    }

    #[Test]
    public function completion_screen_shows_web_and_api_destinations_in_both_mode(): void
    {
        @unlink(storage_path('installed.lock'));
        User::factory()->create(['role' => 'admin']);
        config(['cms.deployment_mode' => 'both']);

        $response = $this->withSession(['installer.admin_verified' => true])->get('/install/done');

        $response->assertOk()
            ->assertSee(__('installer.deployment_both'))
            ->assertSee(route('home'), false)
            ->assertSee(route('login'), false)
            ->assertSee('/api/v1/openapi.yaml')
            ->assertSee('/up');
        self::assertFileExists(storage_path('installed.lock'));
    }

}
