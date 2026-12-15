<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\\Unit\\Models;

use App\\Models\\InviteFriend;
use Carbon\\Carbon;
use Tests\\TestCase;

final class InviteFriendTest extends TestCase
{
    public function test_invitation_uses_email_as_its_non_incrementing_key(): void
    {
        $model = new InviteFriend();
        self::assertSame('invite_friends', $model->getTable());
        self::assertSame('inviteEmail', $model->getKeyName());
        self::assertFalse($model->getIncrementing());
        self::assertFalse($model->usesTimestamps());
    }

    public function test_invitation_casts_invite_time_and_accepts_domain_fields(): void
    {
        $model = new InviteFriend();
        $model->fill([
            'userid' => 27,
            'domainID' => 'root.1',
            'invitetime' => '2026-04-05 06:07:08',
        ]);
        $model->setAttribute('inviteEmail', 'guest@example.test');
        self::assertSame('guest@example.test', $model->getKey());
        self::assertSame(27, $model->userid);
        self::assertSame('root.1', $model->domainID);
        self::assertInstanceOf(Carbon::class, $model->invitetime);
    }
}
