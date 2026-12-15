<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\DomainUploadAttach;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class DomainUploadAttachTest extends TestCase
{
    use RefreshDatabase;

    public function test_upload_metadata_is_persisted_with_integer_user_id(): void
    {
        $attachment = DomainUploadAttach::query()->create([
            'userid' => '12',
            'md5filename' => md5('stored-upload'),
            'filedownloadname' => 'report.pdf',
            'realfilename' => 'stored-report.pdf',
            'extention' => 'pdf',
        ]);

        self::assertGreaterThan(0, $attachment->id);
        self::assertIsInt($attachment->fresh()->userid);
        self::assertSame(12, $attachment->fresh()->userid);
        self::assertSame('report.pdf', $attachment->fresh()->filedownloadname);
    }

    public function test_duplicate_content_hashes_are_rejected_by_the_unique_index(): void
    {
        $attributes = [
            'userid' => 12,
            'md5filename' => md5('duplicate-upload'),
            'filedownloadname' => 'one.pdf',
            'realfilename' => 'one.pdf',
            'extention' => 'pdf',
        ];
        DomainUploadAttach::query()->create($attributes);

        $this->expectException(QueryException::class);
        DomainUploadAttach::query()->create(array_merge($attributes, [
            'filedownloadname' => 'two.pdf',
        ]));
    }
}
