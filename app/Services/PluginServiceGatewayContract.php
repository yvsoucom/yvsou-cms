<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);
namespace App\Services;
interface PluginServiceGatewayContract
{
    public function post(string $plugin, string $operation, array $payload, string $delegationToken, ?string $delegationSessionHandle = null): array;
}
