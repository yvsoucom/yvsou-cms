<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Logging;

use App\Logging\RedactSecretsProcessor;
use Monolog\Level;
use Monolog\LogRecord;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class RedactSecretsProcessorTest extends TestCase
{
    #[Test]
    public function it_redacts_secret_context_fields_and_common_inline_credentials(): void
    {
        $processor = new RedactSecretsProcessor();
        $record = new LogRecord(
            new \DateTimeImmutable(),
            'security',
            Level::Error,
            'APP_KEY=base64-secret Authorization: Bearer abc.def.token',
            [
                'password' => 'smtp-secret',
                'nested' => ['client_secret' => 'oauth-secret'],
                'safe_value' => 'DB_PASSWORD=db-secret',
            ],
        );

        $redacted = $processor($record);

        self::assertSame('[REDACTED]', $redacted->context['password']);
        self::assertSame('[REDACTED]', $redacted->context['nested']['client_secret']);
        self::assertSame('DB_PASSWORD=[REDACTED]', $redacted->context['safe_value']);
        self::assertStringNotContainsString('base64-secret', $redacted->message);
        self::assertStringNotContainsString('abc.def.token', $redacted->message);
    }

    #[Test]
    public function it_never_serializes_throwable_messages_into_log_context(): void
    {
        $processor = new RedactSecretsProcessor();
        $record = new LogRecord(
            new \DateTimeImmutable(),
            'security',
            Level::Error,
            'Operation failed.',
            ['exception' => new \RuntimeException('DB_PASSWORD=database-secret')],
        );

        $redacted = $processor($record);

        self::assertSame([
            'class' => \RuntimeException::class,
            'message' => '[REDACTED]',
        ], $redacted->context['exception']);
    }
}
