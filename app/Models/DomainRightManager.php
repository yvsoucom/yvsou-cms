<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DomainRightManager extends Model
{
    protected $table = 'domain_right_managers';
    protected $primaryKey = 'id';
    public $incrementing = true;
    public $timestamps = false;

    protected $casts = [
        'userid' => 'int',
        'bAddchild' => 'bool',
        'dDelchild' => 'bool',
        'bHide' => 'bool',
        'bTrash' => 'bool',
    ];

    protected $fillable = [
        'domainid',
        'userid',
        'bAddchild',
        'dDelchild',
        'bHide',
        'bTrash',
    ];
}
