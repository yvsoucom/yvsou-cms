<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\View\Components;

use App\View\Components\AppLayout;
use Tests\TestCase;

final class AppLayoutTest extends TestCase
{
    public function test_it_renders_the_authenticated_application_layout(): void
    {
        self::assertSame('layouts.app', (new AppLayout())->render()->getName());
    }

    public function test_rendered_layout_contains_header_footer_and_csrf_metadata(): void
    {
        view()->share('getlangSet', ['en' => 'English']);
        session()->put('human_verified', true);

        $html = (new AppLayout())->render()->render();

        self::assertStringContainsString('<!DOCTYPE html>', $html);
        self::assertStringContainsString('<html lang="en">', $html);
        self::assertStringContainsString('name="csrf-token"', $html);
        self::assertStringContainsString('id="mobile-menu"', $html);
        self::assertStringContainsString(route('privacy'), $html);
    }
}
