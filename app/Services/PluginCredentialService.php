<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);
namespace App\Services;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

final class PluginCredentialService
{
    public function __construct(private readonly PluginRegistrationService $registrations) {}

    public function issue(array $identity,int $ttlSeconds=300): array
    {
        if($ttlSeconds<10||$ttlSeconds>300) throw new \InvalidArgumentException('Plugin credential lifetime must be between 10 and 300 seconds.');
        $plain=Str::random(80);
        Cache::store(config('plugins.auth_cache_store'))->put($this->cacheKey($plain),[
            'registration_id'=>$identity['id'],'key_id'=>$identity['key_id'],'scopes'=>array_values($identity['scopes']),
            'credential_generation'=>(int)($identity['credential_generation']??0)
        ],now()->addSeconds($ttlSeconds));
        return ['access_token'=>$plain,'token_type'=>'Bearer','expires_in'=>$ttlSeconds,'scopes'=>array_values($identity['scopes'])];
    }

    public function resolve(string $plain): ?array
    {
        if($plain===''||strlen($plain)>256) return null;
        $stored=Cache::store(config('plugins.auth_cache_store'))->get($this->cacheKey($plain));
        if(!is_array($stored)||!isset($stored['registration_id'],$stored['key_id'])||!is_array($stored['scopes']??null)) return null;
        $identity=$this->registrations->enabledIdentity((string)$stored['registration_id'],(string)$stored['key_id']);
        if(!$identity || (int)($stored['credential_generation']??0)!==(int)($identity['credential_generation']??0)) return null;
        $scopes=array_values(array_intersect($identity['scopes'],array_filter($stored['scopes'],'is_string')));
        return ['registration_id'=>$identity['id'],'key_id'=>$identity['key_id'],'scopes'=>$scopes];
    }

    private function cacheKey(string $plain): string { return 'plugin-bearer:'.hash('sha256',$plain); }
}
