<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\ApiTokenService;
use App\Services\PluginFilterManager;
use App\Services\PluginServiceGateway;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

final class PluginFilterManagerTest extends TestCase
{
    public function test_filter_returns_original_value_without_authenticated_user(): void
    {
        Auth::shouldReceive('user')->once()->andReturn(null);

        $manager = new PluginFilterManager(
            $this->createMock(PluginServiceGateway::class),
            $this->createMock(ApiTokenService::class),
        );

        self::assertSame('original', $manager->apply('eduplugin', 'course-card', 'original'));
    }
}
