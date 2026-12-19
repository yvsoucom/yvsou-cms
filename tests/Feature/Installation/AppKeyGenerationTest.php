<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Feature\Installation;

use App\Http\Controllers\InstallController;
use Tests\TestCase;

final class AppKeyGenerationTest extends TestCase
{
    public function test_installer_preserves_an_externally_supplied_app_key(): void
    {
        $originalBasePath = base_path();
        $temporaryBasePath = sys_get_temp_dir() . '/yvsou-app-key-' . bin2hex(random_bytes(8));
        mkdir($temporaryBasePath, 0755, true);
        file_put_contents($temporaryBasePath . '/.env', "APP_KEY=\n");

        $previousGetenv = getenv('APP_KEY');
        $hadEnv = array_key_exists('APP_KEY', $_ENV);
        $previousEnv = $_ENV['APP_KEY'] ?? null;
        $hadServer = array_key_exists('APP_KEY', $_SERVER);
        $previousServer = $_SERVER['APP_KEY'] ?? null;
        $previousConfig = config('app.key');
        $externalKey = 'base64:' . base64_encode(random_bytes(32));

        try {
            app()->setBasePath($temporaryBasePath);
            putenv('APP_KEY=' . $externalKey);
            $_ENV['APP_KEY'] = $externalKey;
            $_SERVER['APP_KEY'] = $externalKey;

            self::assertTrue(app(InstallController::class)->generateAppKey());
            self::assertSame("APP_KEY=\n", file_get_contents($temporaryBasePath . '/.env'));
            self::assertSame($externalKey, config('app.key'));
        } finally {
            app()->setBasePath($originalBasePath);

            if ($previousGetenv === false) {
                putenv('APP_KEY');
            } else {
                putenv('APP_KEY=' . $previousGetenv);
            }

            if ($hadEnv) {
                $_ENV['APP_KEY'] = $previousEnv;
            } else {
                unset($_ENV['APP_KEY']);
            }

            if ($hadServer) {
                $_SERVER['APP_KEY'] = $previousServer;
            } else {
                unset($_SERVER['APP_KEY']);
            }

            config(['app.key' => $previousConfig]);

            @unlink($temporaryBasePath . '/.env');
            @rmdir($temporaryBasePath);
        }
    }
    public function test_installer_rejects_an_invalid_external_app_key(): void
    {
        $previousGetenv = getenv('APP_KEY');
        $hadEnv = array_key_exists('APP_KEY', $_ENV);
        $previousEnv = $_ENV['APP_KEY'] ?? null;
        $hadServer = array_key_exists('APP_KEY', $_SERVER);
        $previousServer = $_SERVER['APP_KEY'] ?? null;

        try {
            putenv('APP_KEY=not-a-valid-encryption-key');
            $_ENV['APP_KEY'] = 'not-a-valid-encryption-key';
            $_SERVER['APP_KEY'] = 'not-a-valid-encryption-key';

            self::assertFalse(app(InstallController::class)->generateAppKey());
        } finally {
            if ($previousGetenv === false) {
                putenv('APP_KEY');
            } else {
                putenv('APP_KEY=' . $previousGetenv);
            }

            if ($hadEnv) {
                $_ENV['APP_KEY'] = $previousEnv;
            } else {
                unset($_ENV['APP_KEY']);
            }

            if ($hadServer) {
                $_SERVER['APP_KEY'] = $previousServer;
            } else {
                unset($_SERVER['APP_KEY']);
            }
        }
    }

    public function test_installer_preserves_an_existing_key_in_env_file(): void
    {
        $originalBasePath = base_path();
        $temporaryBasePath = sys_get_temp_dir() . '/yvsou-existing-key-' . bin2hex(random_bytes(8));
        mkdir($temporaryBasePath, 0755, true);

        $existingKey = 'base64:' . base64_encode(random_bytes(32));
        $envContents = 'APP_KEY=' . $existingKey . PHP_EOL;
        file_put_contents($temporaryBasePath . '/.env', $envContents);

        $previousGetenv = getenv('APP_KEY');
        $hadEnv = array_key_exists('APP_KEY', $_ENV);
        $previousEnv = $_ENV['APP_KEY'] ?? null;
        $hadServer = array_key_exists('APP_KEY', $_SERVER);
        $previousServer = $_SERVER['APP_KEY'] ?? null;
        $previousConfig = config('app.key');

        try {
            app()->setBasePath($temporaryBasePath);
            putenv('APP_KEY');
            unset($_ENV['APP_KEY'], $_SERVER['APP_KEY']);

            self::assertTrue(app(InstallController::class)->generateAppKey());
            self::assertSame($envContents, file_get_contents($temporaryBasePath . '/.env'));
            self::assertSame($existingKey, config('app.key'));
        } finally {
            app()->setBasePath($originalBasePath);

            if ($previousGetenv === false) {
                putenv('APP_KEY');
            } else {
                putenv('APP_KEY=' . $previousGetenv);
            }

            if ($hadEnv) {
                $_ENV['APP_KEY'] = $previousEnv;
            } else {
                unset($_ENV['APP_KEY']);
            }

            if ($hadServer) {
                $_SERVER['APP_KEY'] = $previousServer;
            } else {
                unset($_SERVER['APP_KEY']);
            }

            config(['app.key' => $previousConfig]);

            @unlink($temporaryBasePath . '/.env');
            @rmdir($temporaryBasePath);
        }
    }


    public function test_installer_generates_and_persists_a_key_when_none_exists(): void
    {
        $originalBasePath = base_path();
        $temporaryBasePath = sys_get_temp_dir() . '/yvsou-generated-key-' . bin2hex(random_bytes(8));
        mkdir($temporaryBasePath, 0755, true);
        file_put_contents($temporaryBasePath . '/.env', "APP_KEY=\n");

        $previousGetenv = getenv('APP_KEY');
        $hadEnv = array_key_exists('APP_KEY', $_ENV);
        $previousEnv = $_ENV['APP_KEY'] ?? null;
        $hadServer = array_key_exists('APP_KEY', $_SERVER);
        $previousServer = $_SERVER['APP_KEY'] ?? null;
        $previousConfig = config('app.key');

        try {
            app()->setBasePath($temporaryBasePath);
            putenv('APP_KEY');
            unset($_ENV['APP_KEY'], $_SERVER['APP_KEY']);

            self::assertTrue(app(InstallController::class)->generateAppKey());

            $contents = file_get_contents($temporaryBasePath . '/.env');
            self::assertIsString($contents);
            self::assertMatchesRegularExpression('/^APP_KEY=base64:[A-Za-z0-9+\/=]+$/m', $contents);

            preg_match('/^APP_KEY=(base64:[A-Za-z0-9+\/=]+)$/m', $contents, $matches);
            self::assertArrayHasKey(1, $matches);
            self::assertSame($matches[1], config('app.key'));
            self::assertSame($matches[1], getenv('APP_KEY'));
        } finally {
            app()->setBasePath($originalBasePath);

            if ($previousGetenv === false) {
                putenv('APP_KEY');
            } else {
                putenv('APP_KEY=' . $previousGetenv);
            }

            if ($hadEnv) {
                $_ENV['APP_KEY'] = $previousEnv;
            } else {
                unset($_ENV['APP_KEY']);
            }

            if ($hadServer) {
                $_SERVER['APP_KEY'] = $previousServer;
            } else {
                unset($_SERVER['APP_KEY']);
            }

            config(['app.key' => $previousConfig]);

            @unlink($temporaryBasePath . '/.env');
            @rmdir($temporaryBasePath);
        }
    }

}
