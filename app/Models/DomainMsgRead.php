<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * Message read marker stored under the legacy (userid, lang, readtime) composite key.
 *
 * @property int $userid
 * @property Carbon $readtime
 * @property int $lang
 */
class DomainMsgRead extends Model
{
    protected $table = 'domain_msg_reads';
    protected $primaryKey = 'userid';
    protected $keyType = 'int';
    public $incrementing = false;
    public $timestamps = false;

    protected $casts = [
        'userid' => 'int',
        'readtime' => 'datetime',
        'lang' => 'int',
    ];

    protected $fillable = [
        'userid',
        'readtime',
        'lang',
    ];

    /**
     * Keep all three legacy identity columns in update/delete predicates.
     */
    protected function setKeysForSaveQuery($query)
    {
        return $query
            ->where('userid', $this->getOriginal('userid') ?? $this->getAttribute('userid'))
            ->where('lang', $this->getOriginal('lang') ?? $this->getAttribute('lang'))
            ->where('readtime', $this->getOriginal('readtime') ?? $this->getAttribute('readtime'));
    }
}
