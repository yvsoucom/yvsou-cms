<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\PluginShortcodeManager;
use PHPUnit\Framework\TestCase;

final class PluginShortcodeManagerTest extends TestCase
{
    public function test_plugin_shortcode_is_rendered_with_parsed_attributes_and_inner_content(): void
    {
        $registry = new PluginShortcodeManager();
        $manager = $registry->getManager('alpha');
        $manager->register('greet', static fn (array $attributes, string $content): string =>
            'Hello ' . $attributes['name'] . ': ' . trim($content)
        );

        self::assertSame(
            'Hello Ada: welcome',
            $registry->render('[alpha:greet name="Ada"]welcome[/alpha:greet]')
        );
    }

    public function test_unknown_plugin_shortcode_is_preserved_verbatim(): void
    {
        $registry = new PluginShortcodeManager();
        $registry->getManager('alpha');

        $input = '[beta:greet name="Ada"]welcome[/beta:greet]';

        self::assertSame($input, $registry->render($input));
    }

    public function test_each_plugin_uses_a_separate_shortcode_manager(): void
    {
        $registry = new PluginShortcodeManager();

        self::assertSame($registry->getManager('alpha'), $registry->getManager('alpha'));
        self::assertNotSame($registry->getManager('alpha'), $registry->getManager('beta'));
    }
}
