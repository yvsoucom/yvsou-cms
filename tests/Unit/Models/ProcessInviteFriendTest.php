<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\ProcessInviteFriend;
use Tests\TestCase;

final class ProcessInviteFriendTest extends TestCase
{
    public function test_friend_invitation_processing_uses_non_incrementing_legacy_table(): void
    {
        $model = new ProcessInviteFriend();
        self::assertSame('process_invite_friends', $model->getTable());
        self::assertSame('id', $model->getKeyName());
        self::assertFalse($model->getIncrementing());
        self::assertFalse($model->usesTimestamps());
    }

    public function test_handled_state_is_an_integer_and_is_the_only_mass_assignable_field(): void
    {
        $model = new ProcessInviteFriend();
        $model->fill(['handled' => '2', 'userid' => '17', 'friendid' => '23']);

        self::assertSame(2, $model->handled);
        self::assertSame(['handled'], $model->getFillable());
        self::assertNull($model->getAttribute('userid'));
        self::assertNull($model->getAttribute('friendid'));
    }
}
