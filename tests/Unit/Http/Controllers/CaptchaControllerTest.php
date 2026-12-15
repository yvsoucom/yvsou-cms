<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Http\Controllers;

use Tests\TestCase;

final class CaptchaControllerTest extends TestCase
{
    public function test_human_verification_screen_is_rendered(): void
    {
        $this->get('/verify')
            ->assertOk()
            ->assertViewIs('captcha.verify');
    }

    public function test_verification_rejects_a_missing_captcha_answer(): void
    {
        $this->from('/verify')
            ->post(route('verify'), [
                'captcha' => '',
                'drag_verified' => '1',
            ])
            ->assertSessionHasErrors('captcha');

        self::assertFalse(session()->has('human_verified'));
    }

    public function test_verification_requires_the_drag_confirmation_flag(): void
    {
        $this->from('/verify')
            ->post(route('verify'), [
                'captcha' => '',
                'drag_verified' => '',
            ])
            ->assertSessionHasErrors(['captcha', 'drag_verified']);
    }
}
