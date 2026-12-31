<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;

final class CheckPluginScope
{
    public function handle(Request $request,Closure $next,string $scope): mixed
    {
        $scopes=$request->attributes->get('plugin_scopes',[]);
        if(!is_array($scopes)||(!in_array('*',$scopes,true)&&!in_array($scope,$scopes,true))) return response()->json(['success'=>false,'message'=>'Plugin credential lacks the required scope.','required_scope'=>$scope],403);
        return $next($request);
    }
}
