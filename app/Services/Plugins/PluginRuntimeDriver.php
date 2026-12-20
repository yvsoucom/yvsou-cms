<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
declare(strict_types=1);

namespace App\Services\Plugins;

interface PluginRuntimeDriver
{
    /** @return array{active_state:string,sub_state:string,main_pid:int,result:string} */
    public function status(string $pluginId): array;

    public function start(string $pluginId): void;

    public function stop(string $pluginId): void;

    public function restart(string $pluginId): void;
}
