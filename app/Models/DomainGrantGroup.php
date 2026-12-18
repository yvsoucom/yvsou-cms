<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DomainGrantGroup extends Model
{
    protected $table = 'domain_grant_groups';
    protected $primaryKey = 'id';
    public $incrementing = true;
    public $timestamps = false;

    protected $fillable = [
        'domainid',
        'grant_domain',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $grant): void {
            $grant->grant_pair_hash = hash('sha256', strlen((string) $grant->domainid).':'.(string) $grant->domainid.(string) $grant->grant_domain);
        });
    }
}
