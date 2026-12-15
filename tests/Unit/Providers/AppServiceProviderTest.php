<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

final class AppServiceProviderTest extends TestCase
{
    public function test_admin_gate_allows_admins_and_denies_regular_users(): void
    {
        $admin = new User();
        $admin->role = 'admin';

        $member = new User();
        $member->role = 'user';

        self::assertTrue(Gate::forUser($admin)->allows('admin'));
        self::assertFalse(Gate::forUser($member)->allows('admin'));
    }
}
