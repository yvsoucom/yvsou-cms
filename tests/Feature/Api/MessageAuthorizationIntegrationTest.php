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

final class MessageAuthorizationIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_message_list_and_detail_are_limited_to_sender_and_recipient(): void
    {
        $sender = User::factory()->create();
        $recipient = User::factory()->create();
        $outsider = User::factory()->create();

        $incoming = $this->createMessage($sender, $recipient, 'Incoming');
        $outgoing = $this->createMessage($recipient, $sender, 'Outgoing');
        $unrelated = $this->createMessage($sender, $outsider, 'Unrelated');

        $recipientToken = $this->token($recipient, ['messages.read']);

        $this->withToken($recipientToken)
            ->getJson('/api/v1/messages')
            ->assertOk()
            ->assertJsonFragment(['msgid' => $incoming->msgid])
            ->assertJsonFragment(['msgid' => $outgoing->msgid])
            ->assertJsonMissing(['msgid' => $unrelated->msgid]);

        $this->withToken($recipientToken)
            ->getJson('/api/v1/messages/'.$incoming->msgid)
            ->assertOk()
            ->assertJsonPath('data.msgid', $incoming->msgid);

        $this->withToken($recipientToken)
            ->getJson('/api/v1/messages/'.$unrelated->msgid)
            ->assertNotFound();
    }

    public function test_only_the_recipient_can_mark_a_direct_message_as_read(): void
    {
        $sender = User::factory()->create();
        $recipient = User::factory()->create();
        $message = $this->createMessage($sender, $recipient, 'Read boundary');

        $this->withToken($this->token($sender, ['messages.write']))
            ->patchJson('/api/v1/messages/'.$message->msgid.'/read')
            ->assertNotFound();

        $this->assertDatabaseHas('domain_msg_centers', [
            'msgid' => $message->msgid,
            'msg_handled' => 0,
        ]);

        $this->withToken($this->token($recipient, ['messages.write']))
            ->patchJson('/api/v1/messages/'.$message->msgid.'/read')
            ->assertOk();

        $this->assertDatabaseHas('domain_msg_centers', [
            'msgid' => $message->msgid,
            'msg_handled' => 1,
        ]);
    }

    public function test_non_administrators_can_delete_only_their_own_direct_messages(): void
    {
        $sender = User::factory()->create();
        $recipient = User::factory()->create();
        $outsider = User::factory()->create();
        $message = $this->createMessage($sender, $recipient, 'Delete boundary');

        $this->withToken($this->token($recipient, ['messages.write']))
            ->deleteJson('/api/v1/messages/'.$message->msgid)
            ->assertNotFound();

        $this->withToken($this->token($outsider, ['messages.write']))
            ->deleteJson('/api/v1/messages/'.$message->msgid)
            ->assertNotFound();

        $this->assertDatabaseHas('domain_msg_centers', ['msgid' => $message->msgid]);

        $this->withToken($this->token($sender, ['messages.write']))
            ->deleteJson('/api/v1/messages/'.$message->msgid)
            ->assertOk();

        $this->assertDatabaseMissing('domain_msg_centers', ['msgid' => $message->msgid]);
    }

    public function test_administrator_with_message_write_scope_can_delete_any_direct_message(): void
    {
        $sender = User::factory()->create();
        $recipient = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $message = $this->createMessage($sender, $recipient, 'Administrator moderation');

        $this->withToken($this->token($admin, ['messages.write']))
            ->deleteJson('/api/v1/messages/'.$message->msgid)
            ->assertOk()
            ->assertJsonPath('data.id', $message->msgid);

        $this->assertDatabaseMissing('domain_msg_centers', ['msgid' => $message->msgid]);
    }

    public function test_message_creation_rejects_self_delivery_and_invalid_payloads(): void
    {
        $sender = User::factory()->create();
        $token = $this->token($sender, ['messages.write']);

        $this->withToken($token)
            ->postJson('/api/v1/messages', [
                'to_userid' => $sender->id,
                'message' => 'Self delivery',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'You cannot send a message to yourself');

        $this->withToken($token)
            ->postJson('/api/v1/messages', [
                'to_userid' => 999999,
                'message' => 'Invalid recipient',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('to_userid');

        $this->withToken($token)
            ->postJson('/api/v1/messages', [
                'to_userid' => User::factory()->create()->id,
                'message' => str_repeat('x', 60001),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('message');
    }

    public function test_message_sender_and_delivery_state_are_server_controlled(): void
    {
        $sender = User::factory()->create();
        $recipient = User::factory()->create();
        $attacker = User::factory()->create();

        $response = $this->withToken($this->token($sender, ['messages.write']))
            ->postJson('/api/v1/messages', [
                'to_userid' => $recipient->id,
                'message' => 'Forged metadata attempt',
                'from_userid' => $attacker->id,
                'msg_handled' => 1,
                'cast_type' => 1,
                'to_domainid' => 'forged-domain',
            ]);

        $response->assertCreated();

        $this->assertDatabaseHas('domain_msg_centers', [
            'from_userid' => $sender->id,
            'to_userid' => $recipient->id,
            'msg_content' => 'Forged metadata attempt',
            'msg_handled' => 0,
            'cast_type' => 0,
            'to_domainid' => '',
        ]);
        $this->assertDatabaseMissing('domain_msg_centers', [
            'from_userid' => $attacker->id,
            'msg_content' => 'Forged metadata attempt',
        ]);
    }

    private function createMessage(User $sender, User $recipient, string $content): DomainMsgCenter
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
        return app(ApiTokenService::class)->issue($user, 'user', $scopes, 'message-security-test');
    }
}
