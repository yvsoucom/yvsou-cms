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
        private readonly PluginServiceGateway $gateway,
        private readonly ApiTokenService $tokens,
    ) {
    }

    public function apply(string $plugin, string $tag, mixed $value, array $arguments = []): mixed
    {
        $user = Auth::user();
        if (!$user instanceof User || !preg_match('/^[a-z][a-z0-9_-]{1,63}$/', $plugin)) {
            return $value;
        }

        try {
            $token = $this->tokens->issueDelegation($user, $plugin, ['filters.apply']);
            $result = $this->gateway->post($plugin, 'filters/apply', [
                'tag' => $tag,
                'value' => $value,
                'arguments' => $arguments,
            ], $token);

            return array_key_exists('value', $result) ? $result['value'] : $value;
        } catch (\Throwable $exception) {
            report($exception);
            return $value;
        }
    }
}
