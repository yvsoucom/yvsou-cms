<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\ProcessInviteFriend;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ProcessInviteFriendTest extends TestCase
{
    use RefreshDatabase;

    public function test_invitation_state_persists_and_updates_by_both_composite_key_columns(): void
    {
        $record = ProcessInviteFriend::query()->create([
            'user' => 'alice@example.test',
            'friend' => 'bob@example.test',
            'handled' => '0',
        ]);

        self::assertSame('alice@example.test', $record->getKey());
        self::assertSame(0, $record->handled);
        $this->assertDatabaseHas('process_invite_friends', [
            'user' => 'alice@example.test',
            'friend' => 'bob@example.test',
            'handled' => 0,
        ]);

        $record->handled = '1';
        $record->save();

        $this->assertDatabaseHas('process_invite_friends', [
            'user' => 'alice@example.test',
            'friend' => 'bob@example.test',
            'handled' => 1,
        ]);
    }

    public function test_delete_uses_the_complete_composite_key(): void
    {
        $record = ProcessInviteFriend::query()->create([
            'user' => 'alice@example.test',
            'friend' => 'carol@example.test',
            'handled' => 2,
        ]);

        $record->delete();

        $this->assertDatabaseMissing('process_invite_friends', [
            'user' => 'alice@example.test',
            'friend' => 'carol@example.test',
        ]);
    }
}
