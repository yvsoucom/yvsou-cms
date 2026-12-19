<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Services\Plugins\Supervisor;

final class UnavailablePluginSupervisorClient implements PluginSupervisorClient
{
    public function send(SupervisorRequest $request): SupervisorResult
    {
        // No supervisor transport is installed. Never infer success from configuration.
        return SupervisorResult::unavailable();
    }
}
