<?php
// SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\MailSettingsService;
use Illuminate\Http\Request;

final class MailSettingsController extends Controller
{
    public function edit(MailSettingsService $settings)
    {
        return view('admin.mail.mail-settings', [
            'settings' => $settings->read(),
        ]);
    }

    public function update(Request $request, MailSettingsService $settings)
    {
        $validated = $request->validate([
            'host' => ['nullable', 'string', 'max:255'],
            'port' => ['nullable', 'integer', 'between:1,65535'],
            'encryption' => ['nullable', 'in:tls,ssl'],
            'username' => ['nullable', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'max:4096'],
            'from_address' => ['nullable', 'email', 'max:255'],
            'from_name' => ['nullable', 'string', 'max:255'],
        ]);

        $settings->update($validated);

        return redirect()->back()->with('success', 'Mail settings updated.');
    }
}
