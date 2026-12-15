<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Livewire;

use App\Livewire\PostReversionDiff;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

final class PostReversionDiffTest extends TestCase
{
    use RefreshDatabase;

    public function test_missing_revision_id_is_not_rendered_as_an_empty_diff(): void
    {
        $this->expectException(ModelNotFoundException::class);

        Livewire::test(PostReversionDiff::class, ['reversionId' => 999999999]);
    }
}
