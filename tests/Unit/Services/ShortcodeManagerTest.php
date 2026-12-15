<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\ShortcodeManager;
use PHPUnit\Framework\TestCase;

final class ShortcodeManagerTest extends TestCase
{
    public function test_it_registers_and_processes_shortcodes_with_attributes_and_context(): void
    {
        $manager = new ShortcodeManager();
        $manager->register('greeting', static fn (array $attributes, array $context): string =>
            'Hello ' . $attributes['name'] . ' from ' . $context['place']
        );

        self::assertTrue($manager->hasShortcode('greeting'));
        self::assertIsCallable($manager->getShortcodeHandler('greeting'));
        self::assertSame(
            'Hello Ada from Singapore',
            $manager->process('[greeting name="Ada"]', ['place' => 'Singapore'])
        );
    }

    public function test_unknown_shortcodes_are_left_unchanged(): void
    {
        $manager = new ShortcodeManager();

        self::assertFalse($manager->hasShortcode('missing'));
        self::assertSame('[missing]', $manager->process('[missing]'));
    }
}
