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
        if(!$identity) return response()->json(['success'=>false,'message'=>'Plugin credential is invalid, expired, disabled, or revoked.'],401);
        $request->attributes->set('plugin_identity',$identity);
        $request->attributes->set('plugin_scopes',$identity['scopes']);
        return $next($request);
    }
}
