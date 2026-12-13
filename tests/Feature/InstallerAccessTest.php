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
    public function an_existing_admin_can_complete_installation_and_write_the_marker(): void
    {
        @unlink(storage_path('installed.lock'));
        User::factory()->create(['role' => 'admin']);

        $this->get('/install/done')->assertOk();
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

}
