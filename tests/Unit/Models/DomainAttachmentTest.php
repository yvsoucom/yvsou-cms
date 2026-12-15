<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\DomainAttachment;
use Carbon\Carbon;
use Tests\TestCase;

final class DomainAttachmentTest extends TestCase
{
    public function test_attachment_model_maps_legacy_primary_key_and_table(): void
    {
        $attachment = new DomainAttachment();

        self::assertSame('domain_attachments', $attachment->getTable());
        self::assertSame('ID', $attachment->getKeyName());
        self::assertTrue($attachment->getIncrementing());
        self::assertFalse($attachment->usesTimestamps());
    }

    public function test_attachment_attributes_are_cast_and_mass_assignable_as_expected(): void
    {
        $attachment = new DomainAttachment();
        $attachment->fill([
            'post_author' => '27',
            'post_date' => '2026-01-02 03:04:05',
            'guid' => 'https://example.test/uploads/report.pdf',
            'post_mime_type' => 'application/pdf',
            'post_status' => 'inherit',
            'attachment_metadata' => '{"size":123}',
            'attached_file' => '2026/01/report.pdf',
        ]);

        self::assertSame(27, $attachment->post_author);
        self::assertInstanceOf(Carbon::class, $attachment->post_date);
        self::assertSame('2026-01-02 03:04:05', $attachment->post_date->format('Y-m-d H:i:s'));
        self::assertSame('application/pdf', $attachment->post_mime_type);
        self::assertSame('2026/01/report.pdf', $attachment->attached_file);
        self::assertSame([
            'post_author',
            'post_date',
            'guid',
            'post_mime_type',
            'post_status',
            'attachment_metadata',
            'attached_file',
        ], $attachment->getFillable());
    }
}
