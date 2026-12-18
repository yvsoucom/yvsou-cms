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
    public function test_openapi_documents_request_contracts_for_validated_write_endpoints(): void
    {
        $document = file_get_contents(base_path('docs/api/openapi.yaml'));
        self::assertIsString($document);

        $contracts = [
            '/auth/register' => ['requestBody:', 'format: email', 'minLength: 8', 'server-controlled'],
            '/comments' => ['requestBody:', 'comment_content:', 'maxLength: 10000'],
            '/domains' => ['requestBody:', 'parent_domainid:', 'title:', 'lang:', 'maxLength: 200'],
            '/domains/{id}' => ['Move an owned domain to trash', 'descendants are unchanged', "'409'"],
            '/comments/{id}' => ['maxLength: 60000', 'comment author or post owner'],
            '/domains/trash' => ['trashed domains owned by the caller', 'admins can list all'],
            '/domains/{id}/restore' => ['Restore only the selected trashed domain', 'descendants remain unchanged'],
            '/domains/{id}/permanent' => ['Every descendant must already be trashed', 'Missing or active descendants block deletion', "'409'"],
            '/users' => ['requestBody:', 'password:', 'minLength: 8', 'role is assigned by the server'],
            '/messages' => ['requestBody:', 'to_userid:', 'message:', 'maxLength: 60000', 'self-delivery is rejected', "'422'"],
            '/files' => ['requestBody:', 'multipart/form-data', 'format: binary'],
            '/bookings' => ['bookings.read', 'post_title', 'storage paths are excluded'],
            '/posts/{post}/bookings' => ['bookings.write', 'Pending booking created', 'Authors cannot request'],
            '/bookings/{booking}/upload' => ['bookings.write', 'multipart/form-data', '20 MiB'],
            '/bookings/{booking}/download' => ['bookings.read', 'application/octet-stream', 'requester or post owner'],
        ];

        foreach ($contracts as $path => $expectedFragments) {
            $start = strpos($document, '  '.$path.":\n");
            self::assertNotFalse($start, 'OpenAPI path is missing: '.$path);

            $nextPath = strpos($document, "\n  /", $start + 1);
            $section = substr($document, $start, $nextPath === false ? null : $nextPath - $start);

            foreach ($expectedFragments as $fragment) {
                self::assertStringContainsString(
                    $fragment,
                    $section,
                    'OpenAPI contract for '.$path.' is missing '.$fragment
                );
            }
        }

        $registerStart = strpos($document, "  /auth/register:\n");
        $registerEnd = strpos($document, "\n  /", $registerStart + 1);
        $registerSection = substr($document, $registerStart, $registerEnd - $registerStart);
        self::assertStringNotContainsString('role:', $registerSection);
    }

    public function test_openapi_document_is_available_from_the_versioned_api(): void
    {
        $response = $this->get('/api/v1/openapi.yaml');

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/vnd.oai.openapi; charset=UTF-8');
        $this->assertStringContainsString('openapi: 3.1.0', $response->getContent());
        $this->assertStringContainsString('YVSOU CMS REST API', $response->getContent());
    }
}
