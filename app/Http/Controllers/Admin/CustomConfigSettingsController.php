<?php
// SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\CustomPageSettingsService;
use Illuminate\Http\Request;

final class CustomConfigSettingsController extends Controller
{
    public function edit(CustomPageSettingsService $settings)
    {
        $data = $settings->read();

        return view('admin.customconfig.edit', [
            'locale' => $data['locale'],
            'pages' => $data['pages'],
        ]);
    }

    public function update(Request $request, CustomPageSettingsService $settings)
    {
        $validated = $request->validate([
            'about' => ['required', 'string', 'max:50000'],
            'contact' => ['required', 'string', 'max:50000'],
            'terms' => ['required', 'string', 'max:50000'],
            'privacy' => ['required', 'string', 'max:50000'],
        ]);

        $settings->update($validated);

        return redirect()->back()->with('success', 'Updated content for the current locale.');
    }
}
