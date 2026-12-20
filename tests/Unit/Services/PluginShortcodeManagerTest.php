<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\PluginShortcodeManager;
use Tests\TestCase;

final class PluginShortcodeManagerTest extends TestCase
{
    public function test_plugin_shortcode_uses_slash_namespace_and_parsed_attributes(): void
    {
        $registry = new PluginShortcodeManager();
        $manager = $registry->getManager('alpha');
        $manager->register('greet', static fn (array $attributes, string $content): string =>
            'Hello ' . $attributes['name'] . ': ' . trim($content)
        );

        self::assertSame(
            'Hello Ada: welcome',
            $registry->render('[alpha/greet name="Ada"]welcome[/alpha/greet]')
        );
    }

    public function test_unavailable_plugin_shortcode_fails_closed_with_placeholder(): void
    {
        $registry = new PluginShortcodeManager();

        self::assertSame(
            '<span class="plugin-unavailable" data-plugin="beta">Plugin unavailable</span>',
            $registry->render('[beta/greet name="Ada"]welcome[/beta/greet]')
        );
    }

    public function test_each_plugin_uses_a_separate_shortcode_manager(): void
    {
        $registry = new PluginShortcodeManager();

        self::assertSame($registry->getManager('alpha'), $registry->getManager('alpha'));
        self::assertNotSame($registry->getManager('alpha'), $registry->getManager('beta'));
    }

    public function test_legacy_colon_namespace_is_not_dispatched(): void
    {
        $registry = new PluginShortcodeManager();
        $legacy = '[alpha:greet name="Ada"]';

        self::assertSame($legacy, $registry->render($legacy));
    }
}
