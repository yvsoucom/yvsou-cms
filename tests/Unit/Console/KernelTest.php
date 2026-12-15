<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Console;

use Tests\TestCase;

final class KernelTest extends TestCase
{
    public function test_scheduled_cleanup_and_token_pruning_commands_are_registered(): void
    {
        $this->artisan('schedule:list')
            ->expectsOutputToContain('tmp:cleanup')
            ->expectsOutputToContain('tokens:prune')
            ->assertExitCode(0);
    }
}
