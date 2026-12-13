<?php
// SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\DomainName;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class DomainMembershipStatusTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function pending_membership_status_is_preserved_as_two(): void
    {
        $membership = DomainName::query()->create([
            'domainid' => 'private-domain',
            'userid' => 123,
            'checked' => 2,
            'name4group' => 'Pending member',
        ])->fresh();

        self::assertSame(2, $membership->checked);
    }

    #[Test]
    public function blocked_and_active_membership_statuses_remain_distinct(): void
    {
        $active = DomainName::query()->create([
            'domainid' => 'active-domain',
            'userid' => 123,
            'checked' => 0,
            'name4group' => 'Active member',
        ])->fresh();
        $blocked = DomainName::query()->create([
            'domainid' => 'blocked-domain',
            'userid' => 124,
            'checked' => 1,
            'name4group' => 'Blocked member',
        ])->fresh();

        self::assertSame(0, $active->checked);
        self::assertSame(1, $blocked->checked);
    }
}
