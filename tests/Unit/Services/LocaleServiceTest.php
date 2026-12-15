<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\ConstantService;
use App\Services\LocaleService;
use Tests\TestCase;

final class LocaleServiceTest extends TestCase
{
    public function test_it_maps_supported_language_codes_to_ids(): void
    {
        $service = new LocaleService();

        self::assertSame(30, $service->getlangID('en'));
        self::assertSame(1, $service->getlangID('zh'));
        self::assertSame(5, $service->getlangID('ja'));
        self::assertSame(3, $service->getlangID('fr'));
    }

    public function test_it_returns_native_names_for_the_requested_language_set(): void
    {
        $result = (new LocaleService())->getlangSet(['en', 'zh', 'ja']);

        self::assertSame([
            'en' => 'English',
            'zh' => '简体中文',
            'ja' => '日本語',
        ], $result);
    }

    public function test_it_uses_the_current_application_locale_for_language_id(): void
    {
        $previousLocale = app()->getLocale();
        app()->setLocale('ja');

        try {
            self::assertSame(5, (new LocaleService())->getcurlang());
            self::assertSame('ja', (new LocaleService())->getcurlangcode());
        } finally {
            app()->setLocale($previousLocale);
        }
    }

    public function test_supported_locale_configuration_is_consistent_with_language_metadata(): void
    {
        foreach (ConstantService::SUPPORTEDLOCALES as $locale) {
            self::assertArrayHasKey($locale, ConstantService::LANGUAGE_CONFIG);
            self::assertArrayHasKey('id', ConstantService::LANGUAGE_CONFIG[$locale]);
            self::assertArrayHasKey('native', ConstantService::LANGUAGE_CONFIG[$locale]);
        }
    }
}
