<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
declare(strict_types=1);

namespace App\Helpers;

use App\Services\ShortcodeManager;

function do_shortcodes(string $content, array $context = []): string
{
    return app(ShortcodeManager::class)->process($content, $context);
}

function add_shortcode(string $tag, callable $callback): void
{
    app(ShortcodeManager::class)->register($tag, $callback);
}
