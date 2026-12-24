<?php
/**
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
declare(strict_types=1);
namespace App\Services;
use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ApiTokenService
{
    public function issue(User $user, string $type = 'user', array $scopes = [], ?string $name = null, ?int $ttlDays = 7): string
    {
        $plain = Str::random(64);
        ApiToken::create(['user_id'=>$user->id,'name'=>$name,'type'=>$type,'scopes'=>$scopes,
            'token_hash'=>hash('sha256',$plain),'ip'=>request()->ip(),
            'user_agent'=>substr((string)request()->userAgent(),0,255),
            'expires_at'=>$ttlDays ? now()->addDays($ttlDays) : null]);
        return $plain;
    }

    /** @param array<int,string> $scopes */
    public function issueDelegation(User $user, string $plugin, array $scopes, int $ttlSeconds = 60): string
    {
        if (!preg_match('/\A[a-z][a-z0-9_-]{1,63}\z/D',$plugin) || $scopes === [] || $ttlSeconds < 10 || $ttlSeconds > 300) {
            throw new \InvalidArgumentException('Invalid plugin delegation.');
        }
        foreach ($scopes as $scope) if (!in_array($scope,['shortcodes.render','filters.apply'],true)) throw new \InvalidArgumentException('Unsupported plugin scope.');
        $plain=Str::random(64);
        ApiToken::create(['user_id'=>$user->id,'name'=>'Plugin delegation: '.$plugin,'type'=>'plugin_delegation',
            'audience'=>$plugin,'scopes'=>array_values(array_unique($scopes)),'token_hash'=>hash('sha256',$plain),
            'ip'=>request()->ip(),'user_agent'=>substr((string)request()->userAgent(),0,255),'expires_at'=>now()->addSeconds($ttlSeconds)]);
        return $plain;
    }

    /** A delegation is consumed atomically on introspection. */
    public function resolveDelegation(string $plainToken, string $plugin): ?array
    {
        if ($plainToken === '' || !preg_match('/\A[a-z][a-z0-9_-]{1,63}\z/D',$plugin)) return null;
        return DB::transaction(function () use ($plainToken,$plugin): ?array {
            $token=ApiToken::query()->where('token_hash',hash('sha256',$plainToken))->where('type','plugin_delegation')
                ->where('audience',$plugin)->where('is_revoked',false)->whereNotNull('expires_at')
                ->where('expires_at','>',now())->lockForUpdate()->first();
            if (!$token || !is_array($token->scopes)) return null;
            $identity=['subject_id'=>(int)$token->user_id,'plugin'=>(string)$token->audience,
                'scopes'=>array_values(array_filter($token->scopes,'is_string')),'expires_at'=>$token->expires_at->toISOString()];
            $claimed=ApiToken::query()->whereKey($token->getKey())->where('is_revoked',false)
                ->update(['is_revoked'=>true,'last_used_at'=>now()]);
            return $claimed===1 ? $identity : null;
        });
    }

    public function resolve(string $plainToken): ?ApiToken
    {
        $token=ApiToken::where('token_hash',hash('sha256',$plainToken))->whereIn('type',['admin','user','api'])->where('is_revoked',false)->first();
        if (!$token) return null;
        if ($token->expires_at && $token->expires_at->isPast()) { $token->delete(); return null; }
        $token->update(['last_used_at'=>now()]); return $token;
    }
    public function user(string $plainToken): ?User { return $this->resolveUser($plainToken); }
    public function resolveUser(string $plainToken): ?User { return $this->resolve($plainToken)?->user; }
    public function getScopes(string $plainToken): array
    {
        $token=ApiToken::query()->where('token_hash',hash('sha256',$plainToken))->whereIn('type',['admin','user','api'])
            ->where('is_revoked',false)->where(fn($q)=>$q->whereNull('expires_at')->orWhere('expires_at','>',now()))->first();
        return $token && is_array($token->scopes) ? array_values(array_filter($token->scopes,'is_string')) : [];
    }
    public function revoke(string $plainToken): void
    {
        $token=ApiToken::where('token_hash',hash('sha256',$plainToken))->first();
        if ($token) $token->update(['is_revoked'=>true]);
    }
    public function revokeAll(User $user): void { ApiToken::where('user_id',$user->id)->update(['is_revoked'=>true]); }
}
