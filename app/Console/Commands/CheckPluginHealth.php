<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\PluginHealthChecker;
use Illuminate\Console\Command;

final class CheckPluginHealth extends Command
{
    protected $signature = 'plugins:health-check';
    protected $description = 'Check registered plugin instances through their REST health endpoints.';

    public function handle(PluginHealthChecker $checker): int
    {
        $result = $checker->checkAll();
        $this->info("Plugin health checks: {$result['healthy']} healthy, {$result['unhealthy']} unhealthy.");
        return $result['unhealthy'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
