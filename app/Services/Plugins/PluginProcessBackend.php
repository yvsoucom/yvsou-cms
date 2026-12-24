<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Services\Plugins;

/**
 * Platform boundary for controlling an already provisioned plugin instance.
 *
 * Implementations must operate only on host-created service definitions. They
 * must never accept package-provided commands, paths, unit contents or options.
 */
interface PluginProcessBackend
{
    public function start(string $instanceId): void;

    public function stop(string $instanceId): void;

    public function restart(string $instanceId): void;

    /** @return array{load_state:string,active_state:string,sub_state:string,running:bool} */
    public function status(string $instanceId): array;
}
