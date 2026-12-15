<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserLog extends Model
{
    protected $table = 'user_logs';
    protected $primaryKey = 'id';
    public $incrementing = true;
    public $timestamps = false;

    protected $casts = [
        'userid' => 'int',
        'log_date' => 'datetime',
        'lang' => 'int',
        'blog_id' => 'int',
        'loginfailnum' => 'int',
        'floginsum' => 'int',
    ];

    protected $fillable = [
        'userid',
        'log_type',
        'log_date',
        'ip',
        'lang',
        'blog_id',
        'content',
        'where',
        'loginfailnum',
        'floginsum',
    ];
}
