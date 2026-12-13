<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Api;

use Tests\TestCase;

class OpenApiDocumentTest extends TestCase
{
    public function test_openapi_document_is_available_from_the_versioned_api(): void
    {
        $response = $this->get('/api/v1/openapi.yaml');

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/vnd.oai.openapi; charset=UTF-8');
        $this->assertStringContainsString('openapi: 3.1.0', $response->getContent());
        $this->assertStringContainsString('YVSOU CMS REST API', $response->getContent());
    }
}
