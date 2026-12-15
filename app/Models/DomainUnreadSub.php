<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DomainUnreadSub extends Model
{
    protected $table = 'domain_unread_subs';
    protected $primaryKey = 'id';
    public $incrementing = true;
    public $timestamps = false;

    protected $casts = [
        'bUnread' => 'int',
        'userid' => 'int',
    ];

    protected $fillable = [
        'domainid',
        'bUnread',
        'userid',
    ];
}
