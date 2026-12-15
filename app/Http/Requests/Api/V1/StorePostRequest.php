<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StorePostRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'groupid' => ['required', 'string', 'max:600', 'exists:domain_managers,domainid'],
            'post_title' => ['required', 'string', 'max:220'],
            'post_content' => ['required', 'string', 'max:1000000'],
            'rights' => ['sometimes', 'string', 'regex:/^[0-9A-Fa-f]{5}$/'],
            'comment_rights' => ['sometimes', 'string', 'regex:/^[0-9A-Fa-f]{5}$/'],
            'canzip' => ['sometimes', 'boolean'],
        ];
    }
}
