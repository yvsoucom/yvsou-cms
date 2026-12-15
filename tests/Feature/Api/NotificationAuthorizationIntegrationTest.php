<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\DomainMsgCenter;
use App\Models\User;
use App\Services\ApiTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class NotificationAuthorizationIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_unread_notification_list_and_count_are_scoped_to_the_recipient(): void
    {
        $sender = User::factory()->create();
        $recipient = User::factory()->create();
        $other = User::factory()->create();

        $owned = $this->createNotification($sender, $recipient, 'Owned notification');
        $foreign = $this->createNotification($sender, $other, 'Other notification');

        $token = $this->token($recipient, ['messages.read']);

        $this->withToken($token)
            ->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonFragment(['msgid' => $owned->msgid])
            ->assertJsonMissing(['msgid' => $foreign->msgid]);

        $this->withToken($token)
            ->getJson('/api/v1/notifications/unread-count')
            ->assertOk()
            ->assertJsonPath('data.unread_count', 1);
    }

    public function test_only_the_notification_recipient_can_mark_it_as_read(): void
    {
        $sender = User::factory()->create();
        $recipient = User::factory()->create();
        $other = User::factory()->create();
        $notification = $this->createNotification($sender, $recipient, 'Recipient-only');

        $this->withToken($this->token($other, ['messages.write']))
            ->patchJson('/api/v1/notifications/'.$notification->msgid.'/read')
            ->assertNotFound();

        $this->assertDatabaseHas('domain_msg_centers', [
            'msgid' => $notification->msgid,
            'msg_handled' => 0,
        ]);

        $this->withToken($this->token($recipient, ['messages.write']))
            ->patchJson('/api/v1/notifications/'.$notification->msgid.'/read')
            ->assertOk();

        $this->assertDatabaseHas('domain_msg_centers', [
            'msgid' => $notification->msgid,
            'msg_handled' => 1,
        ]);
    }

    private function createNotification(User $sender, User $recipient, string $content): DomainMsgCenter
    {
        return DomainMsgCenter::query()->create([
            'msg_content' => $content,
            'from_userid' => $sender->id,
            'to_userid' => $recipient->id,
            'msg_handled' => 0,
            'to_domainid' => '',
            'cast_type' => 0,
            'lang' => 1,
            'dtime' => now(),
        ]);
    }

    private function token(User $user, array $scopes): string
    {
        return app(ApiTokenService::class)->issue($user, 'user', $scopes, 'notification-security-test');
    }
}
