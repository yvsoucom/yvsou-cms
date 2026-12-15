<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DomainDownloadZip extends Model
{
    protected $table = 'domain_download_zips';
    protected $primaryKey = 'id';
    public $incrementing = true;
    public $timestamps = false;

    protected $casts = [
        'ziptype' => 'int',
        'updatedate' => 'datetime',
    ];

    protected $fillable = [
        'groupid',
        'ziptype',
        'filename',
        'filedownloadname',
        'realfilename',
        'updatedate',
    ];
}
