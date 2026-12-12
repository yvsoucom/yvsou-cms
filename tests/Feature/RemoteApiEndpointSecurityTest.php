<?php
// SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class RemoteApiEndpointSecurityTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function remote_api_endpoint_is_not_available_to_regular_users(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        $this->actingAs($user)
            ->postJson('/websocket/remotecall', [
                'url' => 'https://api.example.com/status',
            ])
            ->assertForbidden();
    }

    #[Test]
    public function administrator_can_call_only_an_allowlisted_https_host(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        config(['services.remote_api.allowed_hosts' => ['api.example.com']]);
        Http::fake([
            'https://api.example.com/status*' => Http::response(['ok' => true], 200),
        ]);

        $this->actingAs($admin)
            ->postJson('/websocket/remotecall', [
                'url' => 'https://api.example.com/status',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true);

        Http::assertSentCount(1);
    }

    #[Test]
    public function administrator_cannot_use_unlisted_or_plain_http_hosts(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        config(['services.remote_api.allowed_hosts' => ['api.example.com']]);
        Http::fake();

        $this->actingAs($admin)
            ->postJson('/websocket/remotecall', [
                'url' => 'http://127.0.0.1/admin',
            ])
            ->assertStatus(422);

        Http::assertNothingSent();
    }
}
