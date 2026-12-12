<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\WebSocket;

use App\Services\ApiTokenService;

final class WsTokenAuthenticator
{
    public function __construct(private readonly ApiTokenService $tokens)
    {
    }

    /**
     * Resolve a bearer token for the WebSocket handshake.
     *
     * @return array{user_id:int,scopes:list<string>}|null
     */
    public function authenticate(string $plainToken): ?array
    {
        if ($plainToken === '' || strlen($plainToken) > 256) {
            return null;
        }

        $token = $this->tokens->resolve($plainToken);
        if ($token === null || $token->user === null) {
            return null;
        }

        $scopes = is_array($token->scopes) ? $token->scopes : [];
        $scopes = array_values(array_filter($scopes, static fn ($scope): bool => is_string($scope)));

        if (!in_array('messages.read', $scopes, true) && !in_array('messages.write', $scopes, true)) {
            return null;
        }

        return [
            'user_id' => (int) $token->user_id,
            'scopes' => $scopes,
        ];
    }
}
