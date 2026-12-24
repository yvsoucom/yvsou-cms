<?php
/**
 * SPDX-FileCopyrightText: (c) 2025 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
declare(strict_types=1);

namespace App\Services;

use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;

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

    public function resolve(string $plainToken): ?ApiToken
    {
        $token = ApiToken::where('token_hash', hash('sha256', $plainToken))
            ->whereIn('type', ['admin', 'user', 'api'])
            ->where('is_revoked', false)->first();
        if (!$token) return null;
        if ($token->expires_at && $token->expires_at->isPast()) {
            $token->delete();
            return null;
        }
        $token->update(['last_used_at' => now()]);
        return $token;
    }

    public function user(string $plainToken): ?User { return $this->resolveUser($plainToken); }
    public function resolveUser(string $plainToken): ?User { return $this->resolve($plainToken)?->user; }

    /** @return array<int, string> */
    public function getScopes(string $plainToken): array
    {
        $token = ApiToken::query()->where('token_hash', hash('sha256', $plainToken))
            ->whereIn('type', ['admin', 'user', 'api'])->where('is_revoked', false)
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->first();
        return $token !== null && is_array($token->scopes)
            ? array_values(array_filter($token->scopes, 'is_string')) : [];
    }

    public function revoke(string $plainToken): void
    {
        $token = ApiToken::where('token_hash', hash('sha256', $plainToken))->first();
        if ($token === null) return;
        if ($token->type === 'plugin_delegation') { $token->delete(); return; }
        $token->update(['is_revoked' => true]);
    }

    public function revokeAll(User $user): void
    {
        ApiToken::where('user_id', $user->id)->update(['is_revoked' => true]);
    }
}
