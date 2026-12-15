<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\DomainName;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

final class DomainNameTest extends TestCase
{
    use RefreshDatabase;

    public function test_membership_helpers_count_and_select_each_status_separately(): void
    {
        DomainName::query()->create([
            'userid' => 11, 'domainid' => 'root.1', 'checked' => 0, 'name4group' => 'Active A',
        ]);
        DomainName::query()->create([
            'userid' => 12, 'domainid' => 'root.1', 'checked' => 0, 'name4group' => 'Active B',
        ]);
        DomainName::query()->create([
            'userid' => 13, 'domainid' => 'root.1', 'checked' => 1, 'name4group' => 'Blocked',
        ]);
        DomainName::query()->create([
            'userid' => 14, 'domainid' => 'root.1', 'checked' => 2, 'name4group' => 'Pending',
        ]);

        self::assertSame(2, DomainName::countJoinGroup('root.1'));
        self::assertSame(1, DomainName::countBlockGroup('root.1'));
        self::assertSame(1, DomainName::countRequestedGroup('root.1'));
        self::assertEqualsCanonicalizing([11, 12], DomainName::getJoinMembers('root.1'));
        self::assertEqualsCanonicalizing([14], DomainName::getNeedApproveMembers('root.1'));
    }

    public function test_get_join_status_returns_the_authenticated_users_status_or_guest_sentinel(): void
    {
        $user = User::factory()->create();
        DomainName::query()->create([
            'userid' => $user->id,
            'domainid' => 'root.private',
            'checked' => 2,
            'name4group' => 'Pending',
        ]);

        Auth::login($user);
        self::assertSame(2, DomainName::getJoinStatus('root.private'));
        self::assertSame(-1, DomainName::getJoinStatus('missing'));

        Auth::logout();
        self::assertSame(-1, DomainName::getJoinStatus('root.private'));
    }
}
