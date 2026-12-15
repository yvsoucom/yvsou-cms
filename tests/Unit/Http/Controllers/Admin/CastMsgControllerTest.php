<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Http\Controllers\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class CastMsgControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_publish_a_broadcast_message(): void
    {
        app()->setLocale('en');
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->post(route('admin.castmsg.update'), ['message' => 'Maintenance starts tonight.'])
            ->assertRedirect(route('home'))
            ->assertSessionHas('message', 'Broadcast message sent!');

        $this->assertDatabaseHas('domain_msg_casts', [
            'msg_content' => 'Maintenance starts tonight.',
            'lang' => app(\App\Services\LocaleService::class)->getcurlang(),
        ]);
    }

    public function test_broadcast_message_is_required(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->post(route('admin.castmsg.update'), ['message' => ''])
            ->assertSessionHasErrors('message');

        $this->assertDatabaseCount('domain_msg_casts', 0);
    }

    public function test_non_admin_cannot_publish_a_broadcast_message(): void
    {
        $member = User::factory()->create(['role' => 'user']);

        $this->actingAs($member)
            ->post(route('admin.castmsg.update'), ['message' => 'Unauthorized broadcast'])
            ->assertForbidden();

        $this->assertDatabaseCount('domain_msg_casts', 0);
    }
}
