<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);
namespace App\Http\Middleware;
use App\Security\PluginRequestNonceStore;
use App\Security\PluginRequestSignature;
use App\Services\PluginRegistrationService;
use Closure;
use Illuminate\Http\Request;

final class PluginRequestAuthentication
{
    public function __construct(private readonly PluginRegistrationService $registrations,private readonly PluginRequestNonceStore $nonces) {}

    public function handle(Request $request,Closure $next): mixed
    {
        $id=(string)$request->header('X-Plugin-Registration-Id');
        $keyId=(string)$request->header('X-Plugin-Key-Id');
        $timestamp=filter_var($request->header('X-Plugin-Timestamp'),FILTER_VALIDATE_INT);
        $nonce=(string)$request->header('X-Plugin-Nonce');
        $signature=(string)$request->header('X-Plugin-Signature');
        if($id===''||$keyId===''||!is_int($timestamp)||abs(time()-$timestamp)>180||$nonce===''||$signature==='') return response()->json(['success'=>false,'message'=>'Plugin authentication required.'],401);
        $identity=$this->registrations->enabledIdentity($id,$keyId);
        if(!$identity) return response()->json(['success'=>false,'message'=>'Plugin identity is not enabled.'],403);
        $audience=rtrim((string)config('app.url'),'/');
        try {
            $message=PluginRequestSignature::message($request->method(),$request->getRequestUri(),$request->getContent(),$id,$keyId,$timestamp,$nonce,$audience);
        } catch(\Throwable) { return response()->json(['success'=>false,'message'=>'Invalid plugin request transcript.'],401); }
        if(!PluginRequestSignature::verify($message,$signature,$this->decode((string)$identity['public_key']))) return response()->json(['success'=>false,'message'=>'Invalid plugin request signature.'],401);
        if(!$this->nonces->claim($id,$keyId,$nonce,300)) return response()->json(['success'=>false,'message'=>'Plugin request replay rejected.'],409);
        $request->attributes->set('plugin_identity',$identity);
        return $next($request);
    }

    private function decode(string $value): string
    {
        $decoded=base64_decode(strtr($value,'-_','+/').str_repeat('=',(4-strlen($value)%4)%4),true);
        return is_string($decoded)?$decoded:'';
    }
}
