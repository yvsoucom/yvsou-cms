<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
declare(strict_types=1);

namespace app\Helpers;

use App\Services\FilterManager;

function apply_filters(string $tag, mixed $value, mixed ...$args): mixed
{
    return app(FilterManager::class)->applyFilters($tag, $value, ...$args);
}

function add_filter(string $tag, callable $callback, int $priority = 10, int $accepted_args = 1): void
{
    app(FilterManager::class)->addFilter($tag, $callback, $priority, $accepted_args);
}
