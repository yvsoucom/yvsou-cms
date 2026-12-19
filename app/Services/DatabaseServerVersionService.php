<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\DB;
use RuntimeException;

final class DatabaseServerVersionService
{
    public function getVersion(): ?string
    {
        $driver = DB::connection()->getDriverName();

        $query = match ($driver) {
            'mysql', 'mariadb' => 'SELECT VERSION() AS version',
            'pgsql' => 'SELECT version() AS version',
            'sqlite' => 'SELECT sqlite_version() AS version',
            'sqlsrv' => 'SELECT @@VERSION AS version',
            default => throw new RuntimeException("Unsupported database driver [{$driver}]."),
        };

        return DB::selectOne($query)?->version;
    }
}
