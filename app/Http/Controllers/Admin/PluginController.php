<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Services\PluginPackageScanner;
use Illuminate\Http\Request;
use RuntimeException;
use Throwable;

final class PluginController extends Controller
{
    public function index() { return view('admin.plugins.index'); }

    public function scan(Request $request, PluginPackageScanner $scanner)
    {
        $request->validate(['plugin_zip' => ['required', 'file', 'mimes:zip', 'max:51200']]);
        try {
            $result = $scanner->scan($request->file('plugin_zip'));
            return back()->with('plugin_scan_result', $result);
        } catch (Throwable $e) {
            report($e);
            return back()->withErrors(['plugin_zip' => 'Plugin archive scan failed: ' . $e->getMessage()]);
        }
    }
}
