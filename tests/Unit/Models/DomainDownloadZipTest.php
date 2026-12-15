<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\DomainDownloadZip;
use Carbon\Carbon;
use Tests\TestCase;

final class DomainDownloadZipTest extends TestCase
{
    public function test_download_zip_model_maps_legacy_table_without_incrementing_key(): void
    {
        $model = new DomainDownloadZip();
        self::assertSame('domain_download_zips', $model->getTable());
        self::assertSame('id', $model->getKeyName());
        self::assertFalse($model->getIncrementing());
        self::assertFalse($model->usesTimestamps());
    }

    public function test_download_metadata_is_cast_and_only_file_fields_are_mass_assignable(): void
    {
        $model = new DomainDownloadZip();
        $model->fill([
            'filename' => 'archive.zip',
            'filedownloadname' => 'research.zip',
            'realfilename' => '/srv/private/archive.zip',
            'updatedate' => '2026-06-07 08:09:10',
        ]);
        $model->forceFill(['ziptype' => '2', 'groupid' => 'root.1']);

        self::assertSame(2, $model->ziptype);
        self::assertSame('root.1', $model->groupid);
        self::assertInstanceOf(Carbon::class, $model->updatedate);
        self::assertSame('research.zip', $model->filedownloadname);
        self::assertSame(['filename', 'filedownloadname', 'realfilename', 'updatedate'], $model->getFillable());
    }
}
