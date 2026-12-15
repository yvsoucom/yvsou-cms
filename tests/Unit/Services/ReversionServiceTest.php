<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\ReversionService;
use PHPUnit\Framework\TestCase;

final class ReversionServiceTest extends TestCase
{
    public function test_it_normalizes_paragraphs_and_line_breaks(): void
    {
        $service = new ReversionService();

        self::assertSame(
            ['Alpha', 'Beta', ''],
            $service->normalizeHtmlToLines('<p><strong>Alpha</strong><br>Beta</p><p></p>')
        );
    }

    public function test_it_escapes_text_when_rendering_lines_as_html(): void
    {
        $service = new ReversionService();

        self::assertSame(
            '<p>Safe &lt;script&gt; text</p><p></p>',
            $service->linesToHtml(['Safe <script> text', ''])
        );
    }

    public function test_generated_diff_reconstructs_the_modified_html(): void
    {
        $service = new ReversionService();
        $base = '<p>First</p><p>Second</p>';
        $modified = '<p>First</p><p>Updated second</p><p>Third</p>';

        $diff = $service->generateCompareJson($base, $modified);
        $reconstructed = $service->reconstructFromDiffRanges($base, $diff);

        self::assertSame($modified, $reconstructed);
    }
}
