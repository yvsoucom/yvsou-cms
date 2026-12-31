<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class PluginRegistration extends Model
{
    protected $fillable = [
        'plugin_slug', 'key_id', 'public_key', 'deployment_type', 'status',
        'approved_scopes', 'runtime_metadata', 'observed_ip', 'approved_at',
        'revoked_at', 'last_seen_at',
    ];

    protected $casts = [
        'approved_scopes' => 'array',
        'runtime_metadata' => 'array',
        'approved_at' => 'datetime',
        'revoked_at' => 'datetime',
        'last_seen_at' => 'datetime',
    ];
}
