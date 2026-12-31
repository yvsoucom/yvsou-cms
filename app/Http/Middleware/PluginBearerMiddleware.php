<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);
namespace App\Http\Middleware;
use App\Services\PluginCredentialService;
use Closure;
use Illuminate\Http\Request;

final class PluginBearerMiddleware
{
    public function __construct(private readonly PluginCredentialService $credentials) {}
    public function handle(Request $request,Closure $next): mixed
    {
        $token=(string)$request->bearerToken();
        $identity=$this->credentials->resolve($token);
        $signedIdentity=$request->attributes->get('plugin_identity');
        if(!$identity||!is_array($signedIdentity)
            ||!hash_equals((string)$identity['registration_id'],(string)($signedIdentity['id']??''))
            ||!hash_equals((string)$identity['key_id'],(string)($signedIdentity['key_id']??''))) {
            return response()->json(['success'=>false,'message'=>'Plugin credential or signed identity is invalid, expired, disabled, or revoked.'],401);
        }
        $request->attributes->set('plugin_identity',$identity);
        $request->attributes->set('plugin_scopes',$identity['scopes']);
        return $next($request);
    }
}
