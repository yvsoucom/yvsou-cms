<?php
/**
* SPDX-FileCopyrightText: (c) 2025  Hangzhou Domain Zones Technology Co., Ltd.
* SPDX-FileContributor: Lican Huang
* @created 2026-05-05
*
* SPDX-License-Identifier: GPL-3.0-or-later
* License: Dual Licensed – GPLv3 or Commercial
*
* This program is free software: you can redistribute it and/or modify
* it under the terms of the GNU General Public License as published by
* the Free Software Foundation, either version 3 of the License, or
* (at your option) any later version.
*
* This program is distributed in the hope that it will be useful,
* but WITHOUT ANY WARRANTY; without even the implied warranty of
* MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
* GNU General Public License for more details.
*
* As an alternative to GPLv3, commercial licensing is available for organizations
* or individuals requiring proprietary usage, private modifications, or support.
*
* Contact: yvsoucom@gmail.com
* GPL License: https://www.gnu.org/licenses/gpl-3.0.html
*/

// app/Services/ApiTokenService.php

namespace App\Services;

use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Support\Str;

class ApiTokenService
{
    public function issue(
        User $user,
        string $type = 'user',
        array $scopes = [],
        ?string $name = null,
        ?int $ttlDays = 7
    ): string {
        $plain = Str::random(64);

        ApiToken::create([
            'user_id' => $user->id,
            'name' => $name,
            'type' => $type,
            'scopes' => $scopes,
            'token_hash' => hash('sha256', $plain),
            'ip' => request()->ip(),
            'user_agent' => substr((string) request()->userAgent(), 0, 255),
            'expires_at' => $ttlDays ? now()->addDays($ttlDays) : null,
        ]);

        return $plain;
    }

    /**
     * Issue a short-lived opaque credential restricted to one plugin instance.
     *
     * @param array<int, string> $scopes
     */
    public function issueDelegation(User $user, string $plugin, array $scopes, int $ttlSeconds = 60): string
    {
        if (!preg_match('/^[a-z][a-z0-9_-]{1,63}$/', $plugin)) {
            throw new \InvalidArgumentException('Invalid plugin audience.');
        }

        if ($ttlSeconds < 10 || $ttlSeconds > 300 || $scopes === []) {
            throw new \InvalidArgumentException('Invalid delegation lifetime or scopes.');
        }

        foreach ($scopes as $scope) {
            if (!is_string($scope) || !in_array($scope, ['shortcodes.render', 'filters.apply'], true)) {
                throw new \InvalidArgumentException('Unsupported plugin delegation scope.');
            }
        }

        $plain = Str::random(64);
        ApiToken::create([
            'user_id' => $user->id,
            'name' => 'Plugin delegation: ' . $plugin,
            'type' => 'plugin_delegation',
            'audience' => $plugin,
            'scopes' => array_values(array_unique($scopes)),
            'token_hash' => hash('sha256', $plain),
            'ip' => request()->ip(),
            'user_agent' => substr((string) request()->userAgent(), 0, 255),
            'expires_at' => now()->addSeconds($ttlSeconds),
        ]);

        return $plain;
    }

    /**
     * Resolve a plugin delegation credential only for its exact audience.
     *
     * @return array{subject_id:int,audience:string,scopes:array<int,string>,expires_at:string}|null
     */
    public function resolveDelegation(string $plainToken, string $plugin): ?array
    {
        if ($plainToken === '' || !preg_match('/^[a-z][a-z0-9_-]{1,63}$/', $plugin)) {
            return null;
        }

        // Claim the delegation atomically so a stolen credential cannot be
        // successfully introspected repeatedly or by concurrent requests.
        return \\Illuminate\\Support\\Facades\\DB::transaction(function () use ($plainToken, $plugin): ?array {
            $token = ApiToken::query()
                ->where('token_hash', hash('sha256', $plainToken))
                ->where('type', 'plugin_delegation')
                ->where('audience', $plugin)
                ->where('is_revoked', false)
                ->whereNotNull('expires_at')
                ->where('expires_at', '>', now())
                ->lockForUpdate()
                ->first();

            if ($token === null || !is_array($token->scopes)) {
                return null;
            }

            $delegation = [
                'subject_id' => (int) $token->user_id,
                'audience' => (string) $token->audience,
                'scopes' => array_values(array_filter($token->scopes, 'is_string')),
                'expires_at' => $token->expires_at->toISOString(),
            ];

            $claimed = ApiToken::query()
                ->whereKey($token->getKey())
                ->where('is_revoked', false)
                ->update([
                    'is_revoked' => true,
                    'last_used_at' => now(),
                ]);

            return $claimed === 1 ? $delegation : null;
        });
    }

    public function resolve(string $plainToken): ?ApiToken
    {
        $hash = hash('sha256', $plainToken);

        $token = ApiToken::where('token_hash', $hash)
            ->whereIn('type', ['admin', 'user', 'api'])
            ->where('is_revoked', false)
            ->first();

        if (!$token) return null;

        if ($token->expires_at && $token->expires_at->isPast()) {
            $token->delete();
            return null;
        }

        $token->update([
            'last_used_at' => now(),
        ]);

        return $token;
    }

    public function user(string $plainToken): ?User
    {
        return $this->resolveUser($plainToken);
    }

    /**
     * Resolve an active bearer token to its owner.
     */
    public function resolveUser(string $plainToken): ?User
    {
        return $this->resolve($plainToken)?->user;
    }

    /**
     * Return scopes only for an active, non-revoked token.
     *
     * @return array<int, string>
     */
    public function getScopes(string $plainToken): array
    {
        $token = ApiToken::query()
            ->where('token_hash', hash('sha256', $plainToken))
            ->whereIn('type', ['admin', 'user', 'api'])
            ->where('is_revoked', false)
            ->where(function ($query): void {
                $query->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            })
            ->first();

        if ($token === null || !is_array($token->scopes)) {
            return [];
        }

        return array_values(array_filter(
            $token->scopes,
            static fn ($scope): bool => is_string($scope)
        ));
    }

    public function revoke(string $plainToken): void
    {
        $token = ApiToken::where('token_hash', hash('sha256', $plainToken))->first();
        if ($token === null) {
            return;
        }

        if ($token->type === 'plugin_delegation') {
            $token->delete();
            return;
        }

        $token->update(['is_revoked' => true]);
    }

    public function revokeAll(User $user): void
    {
        ApiToken::where('user_id', $user->id)
            ->update(['is_revoked' => true]);
    }
}