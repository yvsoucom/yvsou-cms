<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);
namespace App\\Http\\Controllers\\Admin;
use App\\Http\\Controllers\\Controller;
use App\\Models\\User;
use App\\Services\\PluginStartService;
use Illuminate\\Http\\JsonResponse;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\Auth;
use Throwable;
final class PluginStartPageController extends Controller
{
    public function menu(PluginStartService $service): JsonResponse
    {
        $user=Auth::user();abort_unless($user instanceof User,401);
        try{return response()->json($service->menu($user))->header('Cache-Control','no-store, private');}
        catch(Throwable $e){report($e);return response()->json(['message'=>'Plugin menu is unavailable.'],503)->header('Cache-Control','no-store, private');}
    }
    public function execute(Request $request,string $plugin,string $action,PluginStartService $service): JsonResponse
    {
        $input=$request->validate(['arguments'=>['sometimes','array','max:32']]);$user=Auth::user();abort_unless($user instanceof User,401);
        try{return response()->json($service->execute($user,$plugin,$action,$input['arguments']??[]))->header('Cache-Control','no-store, private');}
        catch(Throwable $e){report($e);return response()->json(['message'=>'Plugin action could not be completed.'],422)->header('Cache-Control','no-store, private');}
    }
}
