<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Http\Controllers\Error;

use Tests\TestCase;

final class ErrorControllerTest extends TestCase
{
    public function test_attached_file_error_page_displays_the_requested_error_code(): void
    {
        $response = $this->get(route('error.attachedfile', ['errorno' => 403]));

        $response->assertOk();
        $response->assertViewIs('error.index');
        $response->assertViewHas('errorno', '403');
        $response->assertSee('errorno: 403');
    }
}
