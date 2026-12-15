<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Invitation processing state stored under the legacy (user, friend) composite key.
 */
class ProcessInviteFriend extends Model
{
    protected $table = 'process_invite_friends';
    protected $primaryKey = 'user';
    protected $keyType = 'string';
    public $incrementing = false;
    public $timestamps = false;

    protected $casts = [
        'handled' => 'int',
    ];

    protected $fillable = [
        'user',
        'friend',
        'handled',
    ];

    /**
     * Preserve both columns of the legacy composite key for updates and deletes.
     */
    protected function setKeysForSaveQuery($query)
    {
        return $query
            ->where('user', $this->getOriginal('user') ?? $this->getAttribute('user'))
            ->where('friend', $this->getOriginal('friend') ?? $this->getAttribute('friend'));
    }
}
