<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\FilterManager;
use PHPUnit\Framework\TestCase;

final class FilterManagerTest extends TestCase
{
    public function test_filters_run_in_priority_order_and_receive_only_accepted_arguments(): void
    {
        $manager = new FilterManager();
        $manager->addFilter('title', static fn (string $value): string => $value . '-late', 20, 1);
        $manager->addFilter(
            'title',
            static fn (string $value, string $suffix): string => $value . $suffix,
            5,
            2
        );

        self::assertSame('post-early-late', $manager->applyFilters('title', 'post', '-early'));
    }

    public function test_unknown_filter_returns_the_original_value(): void
    {
        self::assertSame(['id' => 7], (new FilterManager())->applyFilters('missing', ['id' => 7]));
    }

    public function test_filter_callbacks_are_isolated_between_manager_instances(): void
    {
        $first = new FilterManager();
        $second = new FilterManager();

        $first->addFilter('title', static fn (string $value): string => $value . '-first');

        self::assertSame('post-first', $first->applyFilters('title', 'post'));
        self::assertSame('post', $second->applyFilters('title', 'post'));
    }

    public function test_nonexistent_global_callback_is_rejected_with_a_clear_exception(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new FilterManager())->addFilter('title', 'function_that_does_not_exist_yvsou');
    }
}
