<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\RightsService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class RightsServiceTest extends TestCase
{
    public static function permissionBits(): array
    {
        return [
            'show directory uses bit zero' => [1, 'SHOWDIR'],
            'add subdirectory uses bit one' => [2, 'ADDSUB'],
            'read directory uses bit two' => [4, 'READDIR'],
            'write directory uses bit three' => [8, 'WRITEDIR'],
        ];
    }

    #[DataProvider('permissionBits')]
    public function test_it_recognizes_each_domain_permission_bit(int $rights, string $permission): void
    {
        self::assertTrue((new RightsService())->checkPermition($rights, $permission));
    }

    #[DataProvider('permissionBits')]
    public function test_a_permission_bit_does_not_grant_a_different_permission(int $rights, string $permission): void
    {
        $otherPermissions = ['SHOWDIR', 'ADDSUB', 'READDIR', 'WRITEDIR'];
        foreach ($otherPermissions as $otherPermission) {
            if ($otherPermission === $permission) {
                continue;
            }

            self::assertFalse(
                (new RightsService())->checkPermition($rights, $otherPermission),
                sprintf('Bit for %s must not grant %s.', $permission, $otherPermission)
            );
        }
    }

    public function test_it_encodes_permission_values_into_the_legacy_bitmask(): void
    {
        self::assertSame(0, (new RightsService())->encodePermissions([
            'write' => 0, 'read' => 0, 'addchild' => 0, 'showdir' => 0,
        ]));
        self::assertSame(15, (new RightsService())->encodePermissions([
            'write' => 1, 'read' => 1, 'addchild' => 1, 'showdir' => 1,
        ]));
        self::assertSame(10, (new RightsService())->encodePermissions([
            'write' => 1, 'read' => 0, 'addchild' => 1, 'showdir' => 0,
        ]));
    }

    public function test_unknown_permission_types_are_denied(): void
    {
        self::assertFalse((new RightsService())->checkPermition(15, 'ADMIN'));
        self::assertFalse((new RightsService())->checkPermition(15, ''));
    }
}
