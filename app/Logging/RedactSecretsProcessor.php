<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Logging;

use Monolog\LogRecord;

/**
 * Redacts common credential fields before records reach any configured handler.
 *
 * This is defense in depth: callers must still avoid logging raw request data,
 * process output, exception messages, or secret-bearing configuration arrays.
 */
final class RedactSecretsProcessor
{
    private const SENSITIVE_KEY = '/(?:^|[_-])(password|passwd|secret|token|authorization|api[_-]?key|app[_-]?key|app[_-]?previous[_-]?keys|previous[_-]?keys|private[_-]?key|client[_-]?secret|credential)(?:$|[_-])/i';

    public function __invoke(LogRecord $record): LogRecord
    {
        return $record->with(
            message: $this->redactString($record->message),
            context: $this->redactValue($record->context),
            extra: $this->redactValue($record->extra),
        );
    }

    private function redactValue(mixed $value, ?string $key = null): mixed
    {
        if ($key !== null && preg_match(self::SENSITIVE_KEY, $key) === 1) {
            return '[REDACTED]';
        }

        if ($value instanceof \Throwable) {
            return [
                'class' => $value::class,
                'message' => '[REDACTED]',
            ];
        }

        if (is_array($value)) {
            $redacted = [];
            foreach ($value as $childKey => $childValue) {
                $redacted[$childKey] = $this->redactValue(
                    $childValue,
                    is_string($childKey) ? $childKey : null
                );
            }

            return $redacted;
        }

        return is_string($value) ? $this->redactString($value) : $value;
    }

    private function redactString(string $value): string
    {
        $value = preg_replace('/\\bBearer\\s+[A-Za-z0-9._~+\\/-]+=*/i', 'Bearer [REDACTED]', $value) ?? $value;
        $value = preg_replace(
            '/\b(APP_KEY|APP_PREVIOUS_KEYS|DB_PASSWORD|MAIL_PASSWORD|REDIS_PASSWORD|AWS_SECRET_ACCESS_KEY|STRIPE_SECRET_KEY|PAYPAL_CLIENT_SECRET|WECHAT_MCH_KEY|ALIPAY_MERCHANT_PRIVATE_KEY)\s*([=:])\s*([^\s,;]+)/i',
            '$1$2[REDACTED]',
            $value
        ) ?? $value;

        $value = preg_replace(
            '/\b(password|passwd|secret|token|authorization|api[_-]?key|private[_-]?key)\s*([=:])\s*([^\s,;]+)/i',
            '$1$2[REDACTED]',
            $value
        ) ?? $value;

        $value = preg_replace('/\bBearer\s+[A-Za-z0-9._~+\/-]+=*/i', 'Bearer [REDACTED]', $value) ?? $value;
        $value = preg_replace('/(https?:\/\/)[^\s\/:@]+:[^\s\/@]+@/i', '$1[REDACTED]@', $value) ?? $value;

        return $value;
    }
}
