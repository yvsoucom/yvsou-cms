<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\DomainDownloadZip;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class DomainDownloadZipTest extends TestCase
{
    use RefreshDatabase;

    public function test_zip_metadata_persists_group_and_type_fields_with_expected_casts(): void
    {
        $archive = DomainDownloadZip::query()->create([
            'groupid' => 'root.1',
            'ziptype' => '2',
            'filename' => 'archive.zip',
            'filedownloadname' => 'download.zip',
            'realfilename' => 'private/archive.zip',
            'updatedate' => '2026-01-02 03:04:05',
        ]);

        $fresh = $archive->fresh();

        self::assertGreaterThan(0, $fresh->id);
        self::assertSame('root.1', $fresh->groupid);
        self::assertIsInt($fresh->ziptype);
        self::assertSame(2, $fresh->ziptype);
        self::assertSame('download.zip', $fresh->filedownloadname);
        self::assertSame('2026-01-02 03:04:05', $fresh->updatedate->format('Y-m-d H:i:s'));
    }
}
