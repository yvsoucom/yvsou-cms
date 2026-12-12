<?php
/**
 * © 2025 Hangzhou Domain Zones Technology Co., Ltd.
 * Author: Lican Huang
 *
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 * License: Dual Licensed – GPLv3 or Commercial
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * Contact: yvsoucom@gmail.com
 * GPL License: https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

class MailSetting extends Model
{
    private const ALLOWED_KEYS = [
        'host',
        'port',
        'encryption',
        'username',
        'password',
        'from_address',
        'from_name',
    ];

    protected $fillable = ['key', 'value'];
    public $timestamps = true;

    public static function getSettings(): array
    {
        $settings = self::query()
            ->whereIn('key', self::ALLOWED_KEYS)
            ->pluck('value', 'key')
            ->toArray();

        if (isset($settings['password']) && is_string($settings['password']) && $settings['password'] !== '') {
            try {
                $settings['password'] = Crypt::decryptString($settings['password']);
            } catch (DecryptException) {
                // Upgrade legacy plaintext SMTP passwords the first time they are read.
                $legacyPassword = $settings['password'];
                self::query()->updateOrCreate(
                    ['key' => 'password'],
                    ['value' => Crypt::encryptString($legacyPassword)]
                );
                $settings['password'] = $legacyPassword;
            }
        }

        return $settings;
    }

    public static function updateSettings(array $data): void
    {
        foreach ($data as $key => $value) {
            if (!in_array($key, self::ALLOWED_KEYS, true)) {
                throw new \\InvalidArgumentException('Unsupported mail setting key.');
            }

            if ($key === 'password') {
                if ($value === null || $value === '') {
                    continue;
                }

                $value = Crypt::encryptString((string) $value);
            }

            self::updateOrCreate(['key' => $key], ['value' => $value]);
        }
    }
}
