<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Http\Controllers\Toggle;

use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

final class ToggleControllerTest extends TestCase
{
    public function test_missing_cookie_toggles_the_alist_preference_on(): void
    {
        $response = $this->from('/about')->post(route('toggle.alist'));

        $response->assertRedirect('/about');
        self::assertSame('true', $this->cookiePayload($response->headers->getCookies()[0]->getValue()));
    }

    public function test_true_cookie_toggles_the_alist_preference_off(): void
    {
        $response = $this->withCookie('alist', 'true')
            ->from('/about')
            ->post(route('toggle.alist'));

        $response->assertRedirect('/about');
        self::assertSame('false', $this->cookiePayload($response->headers->getCookies()[0]->getValue()));
    }

    public function test_malformed_cookie_falls_back_to_the_enabled_state(): void
    {
        $response = $this->withCookie('alist', 'not-json')
            ->from('/about')
            ->post(route('toggle.alist'));

        self::assertSame('true', $this->cookiePayload($response->headers->getCookies()[0]->getValue()));
    }

    private function cookiePayload(string $encryptedCookie): string
    {
        $decrypted = Crypt::decryptString($encryptedCookie);
        return substr($decrypted, strpos($decrypted, '|') + 1);
    }
}
