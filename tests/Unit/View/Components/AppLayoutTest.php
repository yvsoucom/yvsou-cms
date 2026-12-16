<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\View\Components;

use App\View\Components\AppLayout;
use Illuminate\Support\ViewErrorBag;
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
        self::assertStringContainsString('id="mobile-primary-navigation"', $html);
        self::assertStringContainsString(route('privacy'), $html);
    }

    public function test_blockbot_hides_guest_content_until_human_verification(): void
    {
        config(['yvsou_config.BLOCKBOT' => true]);
        session()->forget('human_verified');
        view()->share('getlangSet', ['en' => 'English']);
        view()->share('errors', new ViewErrorBag());
        view()->startSection('content', 'BLOCKBOT_PROTECTED_CONTENT');

        $html = view('layouts.app')->render();

        self::assertStringContainsString('Please complete human verification above to view content.', $html);
        self::assertStringContainsString('Math CAPTCHA:', $html);
        self::assertStringContainsString('id="guest-captcha-image"', $html);
        self::assertStringContainsString('new URL(image.src, window.location.href)', $html);
        self::assertStringNotContainsString('fetch("captcha/math")', $html);
        self::assertStringNotContainsString('BLOCKBOT_PROTECTED_CONTENT', $html);
    }

    public function test_blockbot_shows_guest_content_after_human_verification(): void
    {
        config(['yvsou_config.BLOCKBOT' => true]);
        session()->put('human_verified', true);
        view()->share('getlangSet', ['en' => 'English']);
        view()->share('errors', new ViewErrorBag());
        view()->startSection('content', 'BLOCKBOT_VERIFIED_CONTENT');

        $html = view('layouts.app')->render();

        self::assertStringContainsString('BLOCKBOT_VERIFIED_CONTENT', $html);
        self::assertStringNotContainsString('Math CAPTCHA:', $html);
    }

}
