<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\\Unit\\Http\\Controllers;

use App\\Http\\Controllers\\InstallController;
use Illuminate\\Support\\Facades\\Config;
use PHPUnit\\Framework\\Attributes\\Test;
use Tests\\TestCase;

final class InstallControllerDatabaseConfigTest extends TestCase
{
    private array $originalEnvironment = [];

    protected function tearDown(): void
    {
        foreach ($this->originalEnvironment as $key => $values) {
            if ($values['process'] === false) {
                putenv($key);
            } else {
                putenv($key . '=' . $values['process']);
            }

            if ($values['env_exists']) {
                $_ENV[$key] = $values['env'];
            } else {
                unset($_ENV[$key]);
            }

            if ($values['server_exists']) {
                $_SERVER[$key] = $values['server'];
            } else {
                unset($_SERVER[$key]);
            }
        }

        parent::tearDown();
    }

    #[Test]
    public function installer_refreshes_mysql_connection_values_after_dotenv_changes(): void
    {
        $this->setEnvironmentValue('DB_DATABASE', 'cms_test');
        $this->setEnvironmentValue('DB_HOST', 'db.internal');
        $this->setEnvironmentValue('DB_PORT', '3307');
        $this->setEnvironmentValue('DB_USERNAME', 'cms_user');
        $this->setEnvironmentValue('DB_PASSWORD', 'test-secret');

        $config = Config::get('database.connections.mysql');
        $config['url'] = 'mysql://stale:stale@old-host/old-db';
        Config::set('database.connections.mysql', $config);

        $this->invokeRefresh('mysql');

        $this->assertNull(Config::get('database.connections.mysql.url'));
        $this->assertSame('cms_test', Config::get('database.connections.mysql.database'));
        $this->assertSame('db.internal', Config::get('database.connections.mysql.host'));
        $this->assertSame('3307', (string) Config::get('database.connections.mysql.port'));
        $this->assertSame('cms_user', Config::get('database.connections.mysql.username'));
        $this->assertSame('test-secret', Config::get('database.connections.mysql.password'));
    }

    #[Test]
    public function installer_refreshes_sqlite_database_path(): void
    {
        $this->setEnvironmentValue('DB_DATABASE', storage_path('sqlite/installer-test.sqlite'));

        $this->invokeRefresh('sqlite');

        $this->assertSame(
            storage_path('sqlite/installer-test.sqlite'),
            Config::get('database.connections.sqlite.database')
        );
        $this->assertNull(Config::get('database.connections.sqlite.url'));
    }

    private function invokeRefresh(string $connection): void
    {
        $method = new \\ReflectionMethod(InstallController::class, 'refreshDatabaseConnectionConfig');
        $method->invoke(app(InstallController::class), $connection);
    }

    private function setEnvironmentValue(string $key, string $value): void
    {
        if (!array_key_exists($key, $this->originalEnvironment)) {
            $processValue = getenv($key);
            $this->originalEnvironment[$key] = [
                'process' => $processValue,
                'env_exists' => array_key_exists($key, $_ENV),
                'env' => $_ENV[$key] ?? null,
                'server_exists' => array_key_exists($key, $_SERVER),
                'server' => $_SERVER[$key] ?? null,
            ];
        }

        putenv("{$key}={$value}");
        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;
    }
}
