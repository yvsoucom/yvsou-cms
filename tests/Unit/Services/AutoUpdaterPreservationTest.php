<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\AutoUpdaterService;
use PHPUnit\Framework\Attributes\Test;
use ReflectionMethod;
use Tests\TestCase;

final class AutoUpdaterPreservationTest extends TestCase
{
    #[Test]
    public function copying_a_core_release_preserves_local_config_extensions_and_user_files(): void
    {
        $root = sys_get_temp_dir() . '/yvsou-preserve-' . bin2hex(random_bytes(8));
        $source = $root . '/source';
        $destination = $root . '/destination';

        mkdir($source . '/config', 0755, true);
        mkdir($source . '/plugins/DefaultTheme', 0755, true);
        mkdir($destination . '/config', 0755, true);
        mkdir($destination . '/plugins/DefaultTheme', 0755, true);
        mkdir($destination . '/plugins/CustomPlugin', 0755, true);
        mkdir($destination . '/themes/PurityTheme', 0755, true);
        mkdir($destination . '/storage/app', 0755, true);

        file_put_contents($source . '/config/version.php', "<?php return ['app_version' => 'v4.0.0.0-alpha'];");
        file_put_contents($source . '/config/app.php', '<?php return [];');
        file_put_contents($source . '/config/auth.php', "<?php return ['guards' => ['web' => ['driver' => 'session', 'provider' => 'users'], 'api' => ['driver' => 'api-token', 'provider' => 'users']]];");
        file_put_contents($source . '/config/websocket.php', <<<'PHP'
<?php return [
    'ws_enabled' => env('WEBSOCKET_ENABLED', false),
    'host' => env('WEBSOCKET_HOST', '127.0.0.1'),
    'port' => env('WEBSOCKET_PORT', 8080),
    'max_message_bytes' => env('WEBSOCKET_MAX_MESSAGE_BYTES', 65536),
    'worker_count' => env('WEBSOCKET_WORKER_COUNT', 1),
    'swoole' => [
        'host' => env('SWOOLE_HOST', '127.0.0.1'),
        'worker_num' => env('SWOOLE_WORKER_NUM', 1),
    ],
];
PHP
        );
        file_put_contents($source . '/config/remote_api.php', "<?php return ['allowed_hosts' => []];");
        file_put_contents($source . '/config/services.php', "<?php return ['remote_api' => ['allowed_hosts' => []]];");
        file_put_contents($source . '/plugins/DefaultTheme/plugin.json', '{"name":"DefaultTheme","version":"new"}');

        file_put_contents($destination . '/config/version.php', "<?php return ['app_version' => 'v3.0.0'];");
        file_put_contents($destination . '/config/app.php', '<?php return ["site" => "local"];');
        file_put_contents($destination . '/config/auth.php', "<?php return ['guards' => ['web' => ['driver' => 'session', 'provider' => 'users']], 'providers' => []];");
        file_put_contents($destination . '/config/websocket.php', <<<'PHP'
<?php return [
    'ws_enabled' => env('WEBSOCKET_ENABLED', true),
    'host' => env('WEBSOCKET_HOST', '0.0.0.0'),
    'port' => env('WEBSOCKET_PORT', 8080),
    'worker_count' => env('WEBSOCKET_WORKER_COUNT', 4),
    'swoole' => [
        'host' => env('SWOOLE_HOST', '0.0.0.0'),
        'worker_num' => env('SWOOLE_WORKER_NUM', 4),
    ],
];
PHP
        );
        file_put_contents($destination . '/config/services.php', "<?php return ['site_service' => 'keep-local'];");
        file_put_contents($destination . '/plugins/DefaultTheme/plugin.json', '{"name":"DefaultTheme","version":"old"}');
        file_put_contents($destination . '/plugins/CustomPlugin/plugin.json', '{"name":"CustomPlugin"}');
        file_put_contents($destination . '/themes/PurityTheme/plugin.json', '{"name":"PurityTheme"}');
        file_put_contents($destination . '/storage/app/user-data.txt', 'keep');
        file_put_contents($destination . '/.env', 'APP_KEY=preserve-this-key');

        try {
            $service = app(AutoUpdaterService::class);
            $method = new ReflectionMethod($service, 'copyFiles');
            $method->invoke($service, $source, $destination, ['.env', 'storage', 'bootstrap/cache']);

            self::assertStringContainsString('v4.0.0.0-alpha', file_get_contents($destination . '/config/version.php'));
            self::assertStringContainsString('local', file_get_contents($destination . '/config/app.php'));
            self::assertStringContainsString("'driver' => 'api-token'", file_get_contents($destination . '/config/auth.php'));
            self::assertStringContainsString("env('WEBSOCKET_ENABLED', false)", file_get_contents($destination . '/config/websocket.php'));
            self::assertStringContainsString("env('WEBSOCKET_HOST', '127.0.0.1')", file_get_contents($destination . '/config/websocket.php'));
            self::assertStringContainsString("'max_message_bytes'", file_get_contents($destination . '/config/websocket.php'));
            self::assertFileExists($destination . '/config/remote_api.php');
            self::assertSame("<?php return ['site_service' => 'keep-local'];", file_get_contents($destination . '/config/services.php'));
            self::assertStringContainsString('new', file_get_contents($destination . '/plugins/DefaultTheme/plugin.json'));
            self::assertFileExists($destination . '/plugins/CustomPlugin/plugin.json');
            self::assertFileExists($destination . '/themes/PurityTheme/plugin.json');
            self::assertSame('keep', file_get_contents($destination . '/storage/app/user-data.txt'));
            self::assertSame('APP_KEY=preserve-this-key', file_get_contents($destination . '/.env'));
        } finally {
            $this->removeTestDirectory($root);
        }
    }

    private function removeTestDirectory(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }

        $items = scandir($path) ?: [];
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $itemPath = $path . DIRECTORY_SEPARATOR . $item;
            if (is_dir($itemPath) && !is_link($itemPath)) {
                $this->removeTestDirectory($itemPath);
            } else {
                @unlink($itemPath);
            }
        }

        @rmdir($path);
    }
}
