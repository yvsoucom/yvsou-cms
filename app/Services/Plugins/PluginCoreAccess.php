<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
namespace App\Services\Plugins;

use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Capability object created by Core and handed to one plugin provider.
 */
final class PluginCoreAccess
{
    public function __construct(
        private readonly string $pluginName,
        private readonly PluginCoreOperationRegistry $registry
    ) {
    }

    public function read(string $operation, array $input = []): mixed
    {
        return $this->registry->execute($this->pluginName, 'read', $operation, $input);
    }

    public function write(string $operation, array $input = []): mixed
    {
        $context = [
            'plugin' => $this->pluginName,
            'operation' => $operation,
            'actor_id' => auth()->id(),
        ];

        try {
            $result = $this->registry->execute($this->pluginName, 'write', $operation, $input);
            Log::info('Approved plugin Core write operation completed.', $context);
            return $result;
        } catch (Throwable $exception) {
            Log::warning('Plugin Core write operation failed or was denied.', $context + [
                'exception' => get_class($exception),
            ]);
            throw $exception;
        }
    }
}
