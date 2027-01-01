<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);
namespace App\Http\Controllers\Api\V1;
use App\Http\Controllers\Controller;
use App\Services\PluginRegistrationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

final class PluginRegistrationController extends Controller
{
    public function register(Request $request,PluginRegistrationService $service): JsonResponse
    {
        $input=$request->validate([
            'display_name'=>['required','string','max:120'],'description'=>['nullable','string','max:2000'],
            'version'=>['nullable','string','max:64'],'operator'=>['nullable','string','max:160'],
            'deployment_type'=>['required','in:local,remote'],'requested_scopes'=>['sometimes','array','max:64'],
            'requested_scopes.*'=>['string','max:96'],'public_key'=>['required','string','max:128'],
            'nonce'=>['required','string','min:16','max:128'],'timestamp'=>['required','integer'],
            'signature'=>['required','string','max:128']
        ]);
        try { $result=$service->requestRegistration($input); return response()->json(['success'=>true]+$result,202)->header('Cache-Control','no-store, private'); }
        catch(Throwable $e) { report($e); return response()->json(['success'=>false,'message'=>'Registration could not be verified.'],422)->header('Cache-Control','no-store, private'); }
    }

    public function poll(Request $request,string $id,PluginRegistrationService $service): JsonResponse
    {
        $input=$request->validate(['key_id'=>['required','string','size:32'],'nonce'=>['required','string','min:16','max:128'],'timestamp'=>['required','integer'],'signature'=>['required','string','max:128']]);
        try { return response()->json(['success'=>true]+$service->poll($id,$input['key_id'],$input['nonce'],(int)$input['timestamp'],$input['signature']))->header('Cache-Control','no-store, private'); }
        catch(Throwable $e) { report($e); return response()->json(['success'=>false,'message'=>'Registration status could not be verified.'],403)->header('Cache-Control','no-store, private'); }
    }

    public function updateMetadata(Request $request,PluginRegistrationService $service): JsonResponse
    {
        $input=$request->validate(['key_id'=>['required','string','size:32'],'metadata'=>['required','array'],'nonce'=>['required','string','min:16','max:128'],'timestamp'=>['required','integer'],'signature'=>['required','string','max:128']]);
        try { $result=$service->updateRuntimeMetadata($input['key_id'],$input['metadata'],$input['signature'],$input['nonce'],(int)$input['timestamp'],(string)$request->ip()); return response()->json(['success'=>true]+$result)->header('Cache-Control','no-store, private'); }
        catch(Throwable $e) { report($e); return response()->json(['success'=>false,'message'=>'Runtime metadata could not be verified.'],403)->header('Cache-Control','no-store, private'); }
    }
    public function approve(Request $request,string $id,PluginRegistrationService $service): JsonResponse
    {
        $input=$request->validate(['scopes'=>['sometimes','array','max:64'],'scopes.*'=>['string','max:96']]);
        try { return response()->json(['success'=>true,'approval'=>$service->approve($id,$input['scopes']??[])])->header('Cache-Control','no-store, private'); }
        catch(Throwable $e) { report($e); return response()->json(['success'=>false,'message'=>'Plugin registration approval failed.'],422); }
    }
    public function enable(string $id,PluginRegistrationService $service): JsonResponse
    {
        try { return response()->json(['success'=>true,'result'=>$service->enable($id)])->header('Cache-Control','no-store, private'); }
        catch(Throwable $e) { report($e); return response()->json(['success'=>false,'message'=>'Plugin enable failed.'],422); }
    }
    public function disable(string $id,PluginRegistrationService $service): JsonResponse
    {
        try { return response()->json(['success'=>true,'result'=>$service->disable($id)])->header('Cache-Control','no-store, private'); }
        catch(Throwable $e) { report($e); return response()->json(['success'=>false,'message'=>'Plugin disable failed.'],422); }
    }
    public function revoke(string $id,PluginRegistrationService $service): JsonResponse
    {
        try { return response()->json(['success'=>true,'revocation'=>$service->revoke($id)])->header('Cache-Control','no-store, private'); }
        catch(Throwable $e) { report($e); return response()->json(['success'=>false,'message'=>'Plugin revocation failed.'],422); }
    }
    public function index(PluginRegistrationService $service): JsonResponse
    {
        return response()->json(['registrations'=>$service->all()])->header('Cache-Control','no-store, private');
    }
}
