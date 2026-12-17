<?php
/**
 * © 2025 Hangzhou Domain Zones Technology Co., Ltd.,     All rights reserved.
 * Author: Lican Huang
 * 
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 * License: Dual Licensed – GPLv3 or Commercial
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * As an alternative to GPLv3, commercial licensing is available for organizations
 * or individuals requiring proprietary usage, private modifications, or support.
 *
 * Contact: yvsoucom@gmail.com
 * GPL License: https://www.gnu.org/licenses/gpl-3.0.html
 */


namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;
class PreventReinstall
{
    public function handle(Request $request, Closure $next)
    {
        
        $installedFlag = storage_path('installed.lock');
        $isInstallRoute = Str::startsWith($request->path(), 'install');

        if ($isInstallRoute) {
            $isInstalled = file_exists($installedFlag);
            $adminAccountExists = false;

            // The marker is runtime state and may not be present after a clean source checkout.
            // A pre-existing administrator account is a second signal that installation is complete.
            if (!$isInstalled) {
                try {
                    $adminAccountExists = Schema::hasTable('users')
                        && DB::table('users')->where('role', 'admin')->exists();
                } catch (Throwable) {
                    // During first installation the database may not yet be configured.
                    $adminAccountExists = false;
                }
            }

            // A missing marker after admin creation is recoverable only after the
            // existing administrator has proved ownership through the recovery form.
            $isAdminRecoveryRoute = $request->is('install/step3')
                || $request->is('install/saveAdmin');
            $isVerifiedCompletionRoute = $request->is('install/done')
                && $request->session()->get('installer.admin_verified') === true;

            if ($isInstalled || ($adminAccountExists && !$isAdminRecoveryRoute && !$isVerifiedCompletionRoute)) {
                return redirect('/')->with('message', 'Site already installed.');
            }
        }

        return $next($request);
    }
}
