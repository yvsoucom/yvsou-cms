<?php
/**
 * SPDX-FileCopyrightText: (c) 2025 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
namespace App\Console;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;
class Kernel extends ConsoleKernel
{
    protected $commands = [\App\Console\Commands\StartWebSocket::class];
    protected function schedule(Schedule $schedule): void
    {
        $schedule->command('tmp:cleanup')->dailyAt('02:00');
        $schedule->command('tokens:prune')->daily();
        $schedule->command('plugins:health-check')->everyMinute()->withoutOverlapping();
    }
    protected function commands(): void { $this->load(__DIR__ . '/Commands'); }
}
