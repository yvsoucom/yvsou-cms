<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Services\PluginPackageScanner;
use App\Services\PluginRegistrationService;
use Illuminate\Http\Request;
use Throwable;

final class PluginController extends Controller
{
    public function index(PluginRegistrationService $registrations)
    {
        return view('admin.plugins.index',['registrations'=>$registrations->all()]);
    }

    public function approve(Request $request,string $id,PluginRegistrationService $service)
    {
        $input=$request->validate(['scopes'=>['sometimes','array','max:64'],'scopes.*'=>['string','max:96']]);
        try { $service->approve($id,$input['scopes']??[]); return back()->with('status','Plugin registration approved. The plugin is registered but Core API access remains disabled.'); }
        catch(Throwable $e) { report($e); return back()->withErrors(['registration'=>'Registration approval failed.']); }
    }

    public function enable(string $id,PluginRegistrationService $service)
    {
        try { $service->enable($id); return back()->with('status','Plugin Core API access enabled.'); }
        catch(Throwable $e) { report($e); return back()->withErrors(['registration'=>'Plugin could not be enabled.']); }
    }

    public function disable(string $id,PluginRegistrationService $service)
    {
        try { $service->disable($id); return back()->with('status','Plugin Core API access disabled. The plugin process was not affected.'); }
        catch(Throwable $e) { report($e); return back()->withErrors(['registration'=>'Plugin could not be disabled.']); }
    }

    public function revoke(string $id,PluginRegistrationService $service)
    {
        try { $service->revoke($id); return back()->with('status','Plugin identity revoked permanently.'); }
        catch(Throwable $e) { report($e); return back()->withErrors(['registration'=>'Plugin revocation failed.']); }
    }

    public function scan(Request $request, PluginPackageScanner $scanner)
    {
        $request->validate(['plugin_zip' => ['required', 'file', 'mimes:zip', 'max:51200']]);
        try { $result=$scanner->scan($request->file('plugin_zip')); return back()->with('plugin_scan_result',$result); }
        catch(Throwable $e) { report($e); return back()->withErrors(['plugin_zip'=>'Plugin archive scan failed.']); }
    }
}
