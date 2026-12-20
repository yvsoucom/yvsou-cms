<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
declare(strict_types=1);

namespace App\Services\Plugins;

use App\Models\User;
use RuntimeException;

/**
 * Issues a plugin credential only after the supervisor freshly confirms that
 * the allowlisted instance is desired-running and healthy.
 */
final class PluginDelegationGateway
{
    public function __construct(
        private readonly PluginRuntimeSupervisor $supervisor,
        private readonly DelegatedCredentialIssuer $issuer,
    ) {
    }

    public function issue(User $user, string $pluginId): string
    {
        if (!$this->supervisor->isReadyForTraffic($pluginId)) {
            throw new RuntimeException('Plugin runtime is not ready for delegated traffic.');
        }

        return $this->issuer->issue($user, $pluginId);
    }
}
