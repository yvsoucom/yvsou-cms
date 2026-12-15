<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\DomainUnreadSub;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class DomainUnreadSubTest extends TestCase
{
    use RefreshDatabase;

    public function test_unread_subscription_uses_the_schema_primary_key_and_casts_status_fields(): void
    {
        $subscription = DomainUnreadSub::query()->create([
            'domainid' => 'root.1',
            'bUnread' => '1',
            'userid' => '42',
        ]);

        $fresh = DomainUnreadSub::query()->findOrFail($subscription->id);

        self::assertSame('id', $fresh->getKeyName());
        self::assertSame('root.1', $fresh->domainid);
        self::assertIsInt($fresh->bUnread);
        self::assertIsInt($fresh->userid);
        self::assertSame(1, $fresh->bUnread);
        self::assertSame(42, $fresh->userid);
    }
}
