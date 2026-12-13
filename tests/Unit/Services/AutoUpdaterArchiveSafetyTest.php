<?php
// SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary


declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\AutoUpdaterService;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

final class AutoUpdaterArchiveSafetyTest extends TestCase
{
    #[Test]
    public function it_rejects_zip_slip_entries_before_extraction(): void
    {
        $root = sys_get_temp_dir() . '/yvsou-updater-' . bin2hex(random_bytes(8));
        $source = $root . '/malicious.zip';
        $destination = $root . '/extract';
        $outside = $root . '/escape.txt';

        mkdir($root, 0755, true);
        mkdir($destination, 0755, true);

        $zip = new ZipArchive();
        self::assertSame(true, $zip->open($source, ZipArchive::CREATE));
        $zip->addFromString('../escape.txt', 'should not be written');
        $zip->close();

        try {
            $service = app(AutoUpdaterService::class);
            $method = new \ReflectionMethod($service, 'extractZipSafely');

            try {
                $method->invoke($service, $source, $destination);
                self::fail('Unsafe ZIP entry should have been rejected.');
            } catch (\ReflectionException $exception) {
                throw $exception;
            } catch (\Throwable $exception) {
                self::assertInstanceOf(RuntimeException::class, $exception->getPrevious() ?? $exception);
            }

            self::assertFileDoesNotExist($outside);
        } finally {
            @unlink($source);
            @unlink($outside);
            @rmdir($destination);
            @rmdir($root);
        }
    }

    #[Test]
    public function it_extracts_a_safe_release_archive(): void
    {
        $root = sys_get_temp_dir() . '/yvsou-updater-' . bin2hex(random_bytes(8));
        $source = $root . '/safe.zip';
        $destination = $root . '/extract';

        mkdir($root, 0755, true);
        mkdir($destination, 0755, true);

        $zip = new ZipArchive();
        self::assertSame(true, $zip->open($source, ZipArchive::CREATE));
        $zip->addFromString('release/README.md', 'safe');
        $zip->close();

        try {
            $service = app(AutoUpdaterService::class);
            $method = new \ReflectionMethod($service, 'extractZipSafely');
            $method->invoke($service, $source, $destination);

            self::assertFileExists($destination . '/release/README.md');
            self::assertSame('safe', file_get_contents($destination . '/release/README.md'));
        } finally {
            @unlink($destination . '/release/README.md');
            @rmdir($destination . '/release');
            @unlink($source);
            @rmdir($destination);
            @rmdir($root);
        }
    }
}
