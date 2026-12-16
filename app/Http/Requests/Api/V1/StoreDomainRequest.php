<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Services\ConstantService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDomainRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $languageIds = array_values(array_map(
            static fn (array $language): int => (int) $language['id'],
            ConstantService::LANGUAGE_CONFIG
        ));

        return [
            'domainid' => ['prohibited'],
            'parent_domainid' => ['required', 'string', 'max:600', 'regex:/^(0|[0-9]+(?:\\.[0-9]+)*)$/'],
            'title' => ['required', 'string', 'min:1', 'max:200'],
            'lang' => ['required', 'integer', Rule::in($languageIds)],
            'description' => ['nullable', 'string'],
            'owner_rights' => ['nullable', 'integer', 'min:0', 'max:255'],
            'own_group_rights' => ['nullable', 'integer', 'min:0', 'max:255'],
            'grant_group_rights' => ['nullable', 'integer', 'min:0', 'max:255'],
            'grant_user_rights' => ['nullable', 'integer', 'min:0', 'max:255'],
            'any_user_rights' => ['nullable', 'integer', 'min:0', 'max:255'],
            'bHide' => ['nullable', 'boolean'],
        ];
    }
}
