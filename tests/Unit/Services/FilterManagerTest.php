<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\FilterManager;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

final class FilterManagerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        (new ReflectionProperty(FilterManager::class, 'filters'))->setValue(null, []);
    }

    protected function tearDown(): void
    {
        (new ReflectionProperty(FilterManager::class, 'filters'))->setValue(null, []);
        parent::tearDown();
    }

    public function test_filters_run_in_priority_order_and_receive_only_accepted_arguments(): void
    {
        FilterManager::addFilter('title', static fn (string $value): string => $value . '-late', 20, 1);
        FilterManager::addFilter(
            'title',
            static fn (string $value, string $suffix): string => $value . $suffix,
            5,
            2
        );

        self::assertSame('post-early-late', FilterManager::applyFilters('title', 'post', '-early'));
    }

    public function test_unknown_filter_returns_the_original_value(): void
    {
        self::assertSame(['id' => 7], FilterManager::applyFilters('missing', ['id' => 7]));
    }

    public function test_nonexistent_global_callback_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        FilterManager::addFilter('title', 'function_that_does_not_exist_yvsou');
    }
}
