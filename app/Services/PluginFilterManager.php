<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);
namespace App\Services;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
final class PluginFilterManager
{
    public function __construct(private readonly PluginServiceGatewayContract $gateway, private readonly PluginDelegationService $delegations, private readonly PluginDelegationSessionService $sessions) {}
    public function apply(string $plugin,string $tag,mixed $value,array $arguments=[]): mixed
    {
        $user=Auth::user();
        if (!$user instanceof User||!preg_match('/\A[a-z][a-z0-9_-]{1,63}\z/D',$plugin)) return $value;
        $token=null; $sessionHandle=null;
        try {
            $sessionHandle=$this->sessions->create($user,$plugin);
            $token=$this->delegations->issue($user,$plugin,['filters.apply'],'filter:'.$tag);
            $result=$this->gateway->post($plugin,'filters/apply',[
                'tag'=>$tag,'value'=>$value,'arguments'=>$arguments,
            ],$token,$sessionHandle);
            if (!array_key_exists('value',$result)) return $value;
            $filtered=$result['value'];
            if (is_string($filtered)) return (new \\HTMLPurifier())->purify($filtered);
            return is_scalar($filtered)||is_array($filtered)||$filtered===null?$filtered:$value;
        } catch (\\Throwable $e) { report($e); return $value; }
        finally {
            if (is_string($token)) $this->delegations->discard($token,$plugin);
            if (is_string($sessionHandle)) $this->sessions->revoke($sessionHandle);
        }
    }
}
