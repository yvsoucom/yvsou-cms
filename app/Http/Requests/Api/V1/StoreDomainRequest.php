<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\\Http\\Requests\\Api\\V1;

use Illuminate\\Foundation\\Http\\FormRequest;

class StoreDomainRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'domainid' => ['required', 'string', 'max:600', 'unique:domain_managers,domainid'],
            'owner_rights' => ['nullable', 'integer', 'min:0', 'max:255'],
            'own_group_rights' => ['nullable', 'integer', 'min:0', 'max:255'],
            'grant_group_rights' => ['nullable', 'integer', 'min:0', 'max:255'],
            'grant_user_rights' => ['nullable', 'integer', 'min:0', 'max:255'],
            'any_user_rights' => ['nullable', 'integer', 'min:0', 'max:255'],
            'bHide' => ['nullable', 'boolean'],
        ];
    }
}
