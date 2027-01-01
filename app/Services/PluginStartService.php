<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);
namespace App\\Services;
use App\\Models\\User;
use HTMLPurifier;
use RuntimeException;
final class PluginStartService
{
    public function __construct(private readonly PluginRegistrationService $registrations, private readonly PluginDelegationService $delegations, private readonly PluginServiceGatewayContract $gateway) {}
    public function menu(User $user): array
    {
        $plugins=[];
        foreach($this->registrations->enabledPluginsForScope('menus.read') as $plugin){
            $namespace=(string)$plugin['namespace']; $token=null;
            try{
                $token=$this->delegations->issue($user,$namespace,['menus.read'],'menu:tree');
                $result=$this->gateway->post($namespace,'menu/tree',[],$token);
                $tree=$result['menu']??null;
                if(!is_array($tree)||!$this->validTree($tree))continue;
                $plugins[]=['plugin'=>$namespace,'label'=>(string)$plugin['display_name'],'menu'=>$tree];
            }catch(\\Throwable $e){report($e);}
            finally{if(is_string($token))$this->delegations->discard($token,$namespace);}
        }
        return ['plugins'=>$plugins];
    }
    public function execute(User $user,string $plugin,string $action,array $arguments=[]): array
    {
        if(!preg_match('/\\A[a-z][a-z0-9_-]{1,63}\\z/D',$plugin)||!preg_match('/\\A[a-z][a-z0-9_-]{0,63}\\z/D',$action)||count($arguments)>32)throw new RuntimeException('Invalid plugin action request.');
        $available=false;foreach($this->registrations->enabledPluginsForScope('menus.read') as $p)if(($p['namespace']??null)===$plugin){$available=true;break;}
        if(!$available)throw new RuntimeException('Plugin is not available in the Start menu.');
        $menuToken=$this->delegations->issue($user,$plugin,['menus.read'],'menu:tree');
        try{$manifest=$this->gateway->post($plugin,'menu/tree',[],$menuToken);}
        finally{$this->delegations->discard($menuToken,$plugin);}
        if(!$this->containsAction(is_array($manifest['menu']??null)?$manifest['menu']:[],$action))throw new RuntimeException('Plugin action is not present in its current menu manifest.');
        $token=$this->delegations->issue($user,$plugin,['actions.execute'],'action:'.$action);
        try{
            $result=$this->gateway->post($plugin,'actions/execute',['action'=>$action,'arguments'=>$arguments],$token);
            $html=$result['html']??null;if(!is_string($html)||strlen($html)>131072)throw new RuntimeException('Plugin action returned invalid content.');
            return ['plugin'=>$plugin,'action'=>$action,'html'=>(new HTMLPurifier())->purify($html)];
        }finally{$this->delegations->discard($token,$plugin);}
    }
    private function containsAction(array $nodes,string $action): bool
    {foreach($nodes as $n){if(!is_array($n))continue;if(($n['action']??null)===$action)return true;if(is_array($n['children']??null)&&$this->containsAction($n['children'],$action))return true;}return false;}
    private function validTree(array $nodes,int $depth=0,array &$ids=[]): bool
    {
        if($depth>8||count($nodes)>100)return false;
        foreach($nodes as $n){
            if(!is_array($n)||!is_string($n['id']??null)||!preg_match('/\\A[a-z][a-z0-9_-]{0,63}\\z/D',$n['id'])||isset($ids[$n['id']])||!is_string($n['label']??null)||trim($n['label'])===''||strlen($n['label'])>120)return false;
            $ids[$n['id']]=true;$children=$n['children']??[];$action=$n['action']??null;
            if(!is_array($children)||($children!==[]&&$action!==null)||($children===[]&&(!is_string($action)||!preg_match('/\\A[a-z][a-z0-9_-]{0,63}\\z/D',$action))))return false;
            if($children!==[]&&!$this->validTree($children,$depth+1,$ids))return false;
        }return true;
    }
}
