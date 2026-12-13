<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Http\Controllers\Api\V1\Support\ApiTokenService;
use App\Models\DemoTask;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DemoTaskRestApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_api_returns_service_unavailable_before_installation_creates_its_table(): void
    {
        Schema::shouldReceive('hasTable')
            ->once()
            ->with('demo_tasks')
            ->andReturn(false);

        $this->postJson('/api/v1/demo/tasks', ['title' => 'Before installation'])
            ->assertStatus(503);
    }

    public function test_demo_task_list_is_readable_without_a_token(): void
    {
        DemoTask::query()->create(['title' => 'Public example']);

        $this->getJson('/api/v1/demo/tasks')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.data.0.title', 'Public example');
    }

    public function test_demo_task_writes_require_a_bearer_token_and_scope(): void
    {
        $this->postJson('/api/v1/demo/tasks', ['title' => 'No token'])
            ->assertUnauthorized();

        $user = $this->makeUser();
        $token = app(ApiTokenService::class)->issue($user, 'user', ['posts.write'], 'wrong-scope');

        $this->withToken($token)
            ->postJson('/api/v1/demo/tasks', ['title' => 'Wrong scope'])
            ->assertForbidden();
    }

    public function test_full_crud_lifecycle_persists_in_the_configured_database(): void
    {
        $user = $this->makeUser();
        $token = app(ApiTokenService::class)->issue($user, 'user', ['demo.tasks.read', 'demo.tasks.write'], 'demo-api');
        $headers = ['Authorization' => 'Bearer '.$token];

        $created = $this->withHeaders($headers)
            ->postJson('/api/v1/demo/tasks', [
                'title' => 'Prepare release',
                'description' => 'Exercise POST, GET, PUT, PATCH and DELETE.',
            ])
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.title', 'Prepare release')
            ->assertJsonPath('data.status', 'pending');

        $id = (int) $created->json('data.id');

        $this->assertDatabaseHas('demo_tasks', [
            'id' => $id,
            'title' => 'Prepare release',
            'created_by' => $user->id,
        ]);

        $this->withHeaders($headers)
            ->getJson('/api/v1/demo/tasks/'.$id)
            ->assertOk()
            ->assertJsonPath('data.id', $id);

        $this->withHeaders($headers)
            ->putJson('/api/v1/demo/tasks/'.$id, [
                'title' => 'Release candidate',
                'description' => 'Complete replacement.',
                'status' => 'in_progress',
            ])
            ->assertOk()
            ->assertJsonPath('data.title', 'Release candidate')
            ->assertJsonPath('data.status', 'in_progress');

        $this->withHeaders($headers)
            ->patchJson('/api/v1/demo/tasks/'.$id, ['status' => 'completed'])
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.title', 'Release candidate');

        $this->withHeaders($headers)
            ->deleteJson('/api/v1/demo/tasks/'.$id)
            ->assertOk()
            ->assertJsonPath('data.id', $id);

        $this->assertDatabaseMissing('demo_tasks', ['id' => $id]);
    }

    public function test_validation_filtering_pagination_and_not_found_responses(): void
    {
        $user = $this->makeUser();
        $token = app(ApiTokenService::class)->issue($user, 'user', ['demo.tasks.read', 'demo.tasks.write'], 'demo-api');

        $this->withToken($token)
            ->postJson('/api/v1/demo/tasks', ['title' => ''])
            ->assertUnprocessable();

        DemoTask::query()->create(['title' => 'Pending task', 'status' => 'pending']);
        DemoTask::query()->create(['title' => 'Completed task', 'status' => 'completed']);

        $this->getJson('/api/v1/demo/tasks?status=completed&per_page=1')
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.title', 'Completed task');

        $this->getJson('/api/v1/demo/tasks/999999')->assertNotFound();
        $this->withToken($token)
            ->putJson('/api/v1/demo/tasks/999999', [
                'title' => 'Missing',
                'description' => null,
                'status' => 'pending',
            ])
            ->assertNotFound();
    }

    private function makeUser(): User
    {
        return User::query()->create([
            'name' => 'demo-api-'.uniqid(),
            'alias_name' => 'demo-api-alias-'.uniqid(),
            'email' => 'demo-api-'.uniqid().'@example.test',
            'password' => Hash::make('test-password'),
            'role' => 'user',
        ]);
    }
}
