<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Auth;

final class PluginFilterManager
{
    public function __construct(
        private readonly PluginServiceGatewayContract $gateway,
        private readonly ApiTokenService $tokens,
        private readonly PluginSupervisorManager $supervisor,
    ) {
    }

    public function apply(string $plugin, string $tag, mixed $value, array $arguments = []): mixed
    {
        $user = Auth::user();
        if (!$user instanceof User || !preg_match('/^[a-z][a-z0-9_-]{1,63}$/', $plugin)) {
            return $value;
        }

        $token = null;
        try {
            $instance = $this->supervisor->getRunningInstance($plugin);
            $instanceId = $instance['instance_id'];
            $token = $this->tokens->issueDelegation($user, $plugin, ['filters.apply'], $instanceId);
            $result = $this->gateway->post($plugin, 'filters/apply', [
                'tag' => $tag,
                'value' => $value,
                'arguments' => $arguments,
            ], $token, $instanceId);

            if (!array_key_exists('value', $result)) {
                return $value;
            }

            $filtered = $result['value'];
            if (is_string($filtered)) {
                return (new \HTMLPurifier())->purify($filtered);
            }

            return is_scalar($filtered) || is_array($filtered) || $filtered === null
                ? $filtered
                : $value;
        } catch (\Throwable $exception) {
            report($exception);
            return $value;
        } finally {
            if (is_string($token)) {
                $this->tokens->revoke($token);
            }
        }
    }
}
