<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;

final class PluginController extends Controller
{
    public function index()
    {
        return view('admin.plugins.index');
    }
}
