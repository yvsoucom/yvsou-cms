<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\CacheLock;
use Tests\TestCase;

final class CacheLockTest extends TestCase
{
    public function test_cache_lock_uses_the_framework_cache_locks_schema(): void
    {
        $lock = new CacheLock();

        self::assertSame('cache_locks', $lock->getTable());
        self::assertSame('key', $lock->getKeyName());
        self::assertFalse($lock->getIncrementing());
        self::assertFalse($lock->usesTimestamps());
    }

    public function test_expiration_is_cast_to_an_integer_and_owner_fields_are_mass_assignable(): void
    {
        $lock = new CacheLock();
        $lock->forceFill([
            'key' => 'lock:reports',
            'owner' => 'worker-1',
            'expiration' => '1760000000',
        ]);

        self::assertSame('lock:reports', $lock->getKey());
        self::assertSame('worker-1', $lock->owner);
        self::assertSame(1760000000, $lock->expiration);
        self::assertSame(['owner', 'expiration'], $lock->getFillable());
    }
}
