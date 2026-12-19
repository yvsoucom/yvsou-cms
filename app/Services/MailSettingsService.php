<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Services;

use App\Models\MailSetting;

/**
 * Shared SMTP settings workflow for Blade and the Headless API.
 *
 * The decrypted password is used only to update runtime mail configuration;
 * read responses expose a boolean instead of the secret itself.
 */
final class MailSettingsService
{
    /**
     * @return array<string, mixed>
     */
    public function read(): array
    {
        $settings = MailSetting::getSettings();
        $password = $settings['password'] ?? null;
        unset($settings['password']);
        if (isset($settings['port']) && is_numeric($settings['port'])) {
            $settings['port'] = (int) $settings['port'];
        }

        $settings['has_password'] = is_string($password) && $password !== '';

        return $settings;
    }

    /**
     * @param array<string, mixed> $validated
     * @return array<string, mixed>
     */
    public function update(array $validated): array
    {
        MailSetting::updateSettings($validated);
        $settings = MailSetting::getSettings();
        $port = $settings['port'] ?? null;
        if ($port !== null && is_numeric($port)) {
            $port = (int) $port;
        }

        config([
            'mail.mailers.smtp.host' => $settings['host'] ?? null,
            'mail.mailers.smtp.port' => $port,
            'mail.mailers.smtp.encryption' => $settings['encryption'] ?? null,
            'mail.mailers.smtp.username' => $settings['username'] ?? null,
            'mail.mailers.smtp.password' => $settings['password'] ?? null,
            'mail.from.address' => $settings['from_address'] ?? null,
            'mail.from.name' => $settings['from_name'] ?? null,
        ]);

        return $this->read();
    }
}
