<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);

namespace App\Contracts\Plugins;

use App\Data\Plugins\VerifiedPluginProcess;

/**
 * Trusted process-control boundary for isolated plugin applications.
 *
 * Local implementations manage child OS processes. Remote implementations
 * communicate with a separately authenticated deployment agent. Both return
 * the same attested process value and never execute plugin code in Core.
 */
interface PluginProcessBackend
{
    /**
     * Start one configured instance. The backend must resolve its launch
     * specification from trusted installation metadata, never caller strings.
     */
    public function start(string $instanceId): VerifiedPluginProcess;

    /** @return iterable<VerifiedPluginProcess> */
    public function discover(): iterable;

    /** Stop only the exact configured instance; throw unless stop is confirmed. */
    public function stop(string $instanceId): void;
}
