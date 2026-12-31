<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);
namespace App\Http\Controllers\Api\V1;
use App\Http\Controllers\Controller;
use App\Services\PluginCredentialService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PluginCredentialController extends Controller
{
    public function issue(Request $request,PluginCredentialService $credentials): JsonResponse
    {
        $identity=$request->attributes->get('plugin_identity');
        abort_unless(is_array($identity),401);
        return response()->json(['success'=>true]+$credentials->issue($identity,300))
            ->header('Cache-Control','no-store, private');
    }
}
