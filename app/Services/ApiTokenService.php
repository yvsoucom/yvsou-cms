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

    /** @param array<int, string> $scopes */
    public function issueDelegation(User $user, string $plugin, array $scopes, string $instanceId, int $ttlSeconds = 60): string
    {
        if (!preg_match('/^[a-z][a-z0-9_-]{1,63}$/', $plugin)
            || !preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{0,127}$/', $instanceId)) {
            throw new \InvalidArgumentException('Invalid plugin instance audience.');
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
            'instance_id' => $instanceId,
            'scopes' => array_values(array_unique($scopes)),
            'token_hash' => hash('sha256', $plain),
            'ip' => request()->ip(),
            'user_agent' => substr((string) request()->userAgent(), 0, 255),
            'expires_at' => now()->addSeconds($ttlSeconds),
        ]);
        return $plain;
    }

    /** @return array{subject_id:int,audience:string,instance_id:string,scopes:array<int,string>,expires_at:string}|null */
    public function resolveDelegation(string $plainToken, string $plugin, string $instanceId): ?array
    {
        if ($plainToken === '' || !preg_match('/^[a-z][a-z0-9_-]{1,63}$/', $plugin)
            || !preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{0,127}$/', $instanceId)) {
            return null;
        }

        return DB::transaction(function () use ($plainToken, $plugin, $instanceId): ?array {
            $token = ApiToken::query()
                ->where('token_hash', hash('sha256', $plainToken))
                ->where('type', 'plugin_delegation')
                ->where('audience', $plugin)
                ->where('instance_id', $instanceId)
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
                'instance_id' => (string) $token->instance_id,
                'scopes' => array_values(array_filter($token->scopes, 'is_string')),
                'expires_at' => $token->expires_at->toISOString(),
            ];
            $claimed = ApiToken::query()->whereKey($token->getKey())
                ->where('is_revoked', false)
                ->update(['is_revoked' => true, 'last_used_at' => now()]);
            return $claimed === 1 ? $delegation : null;
        });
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
