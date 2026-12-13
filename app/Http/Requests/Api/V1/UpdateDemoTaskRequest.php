<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDemoTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $isPut = $this->isMethod('put');

        return [
            'title' => [$isPut ? 'required' : 'sometimes', 'string', 'max:255'],
            'description' => [$isPut ? 'present' : 'sometimes', 'nullable', 'string', 'max:10000'],
            'status' => [$isPut ? 'required' : 'sometimes', 'string', Rule::in(['pending', 'in_progress', 'completed'])],
        ];
    }
}
