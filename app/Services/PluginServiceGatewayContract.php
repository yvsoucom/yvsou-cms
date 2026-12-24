<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Services;

interface PluginServiceGatewayContract
{
    /** @return array<string, mixed> */
    public function post(string $plugin, string $operation, array $payload, string $delegationToken, ?string $expectedInstanceId = null): array;
}
