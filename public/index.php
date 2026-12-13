<?php
// SPDX-FileCopyrightText: 2025 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileCopyrightText: 2025  
// SPDX-FileContributor: Lican Huang
//
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

/**
 * This program is dual-licensed under GPLv3 or a commercial license.
 * See the GPLv3 license at: https://www.gnu.org/licenses/gpl-3.0.html
 * For commercial use, contact: yvsoucom@gmail.com
 */

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Str;


define('LARAVEL_START', microtime(true));

$installedFlag = __DIR__ . '/../storage/installed.lock';
$inInstaller = strpos($_SERVER['REQUEST_URI'] ?? '/', '/install') !== false;
$basePath = dirname(__DIR__);
$envPath = $basePath . '/.env';
$installEnvPath = $basePath . '/env.example';

if (!file_exists($installedFlag)) {
    foreach ([
        $basePath . '/storage',
        $basePath . '/storage/app',
        $basePath . '/storage/app/private',
        $basePath . '/storage/app/public',
        $basePath . '/storage/app/protected-files',
        $basePath . '/storage/app/tmp',
        $basePath . '/storage/framework',
        $basePath . '/storage/framework/cache',
        $basePath . '/storage/framework/sessions',
        $basePath . '/storage/framework/testing',
        $basePath . '/storage/framework/views',
        $basePath . '/storage/logs',
    ] as $directory) {
        if (!is_dir($directory)) {
            mkdir($directory, 0775, true);
        }
    }
}

if (!file_exists($envPath)) {
    if (!is_file($installEnvPath) || !copy($installEnvPath, $envPath)) {
        http_response_code(500);
        exit('Unable to create .env from env.example. Check the application directory permissions.');
    }
}

// Generate APP_KEY before Laravel's cookie/session middleware, but never rotate a configured key.
if (!file_exists($installedFlag) && is_file($envPath)) {
    if (!is_readable($envPath)) {
        http_response_code(500);
        exit('The .env file is not readable. Check file permissions before installation.');
    }

    $envContents = file_get_contents($envPath);
    $hasAppKey = preg_match('/^APP_KEY\s*=\s*([^#\r\n]*?)(?:\s+#.*)?$/m', $envContents, $keyMatch) === 1
        && trim($keyMatch[1], " \t\n\r\0\x0B\"'") !== '';
    $runtimeAppKey = getenv('APP_KEY');
    if ($runtimeAppKey === false || trim((string) $runtimeAppKey) === '') {
        $runtimeAppKey = $_ENV['APP_KEY'] ?? $_SERVER['APP_KEY'] ?? '';
    }
    $hasRuntimeAppKey = is_string($runtimeAppKey) && trim($runtimeAppKey) !== '';

    if (!$hasAppKey && !$hasRuntimeAppKey) {
        if (!is_writable($envPath)) {
            http_response_code(500);
            exit('The .env file is not writable and APP_KEY is missing. Check file permissions before installation.');
        }

        $appKey = 'base64:' . base64_encode(random_bytes(32));
        if (preg_match('/^APP_KEY\s*=.*$/m', $envContents) === 1) {
            $envContents = preg_replace('/^APP_KEY\s*=.*$/m', 'APP_KEY=' . $appKey, $envContents, 1);
        } else {
            $envContents = rtrim($envContents) . PHP_EOL . 'APP_KEY=' . $appKey . PHP_EOL;
        }

        if (file_put_contents($envPath, $envContents, LOCK_EX) === false) {
            http_response_code(500);
            exit('Unable to write APP_KEY to .env. Check file permissions.');
        }

        putenv('APP_KEY=' . $appKey);
        $_ENV['APP_KEY'] = $appKey;
        $_SERVER['APP_KEY'] = $appKey;
    } else {
        // Dotenv's immutable loader does not replace an empty process-level APP_KEY.
        $envKey = trim((string) ($keyMatch[1] ?? ''), " \t\n\r\0\x0B\"'");
        $runtimeKey = getenv('APP_KEY') ?: ($_ENV['APP_KEY'] ?? $_SERVER['APP_KEY'] ?? '');
        if (!is_string($runtimeKey) || trim($runtimeKey) === '') {
            putenv('APP_KEY=' . $envKey);
            $_ENV['APP_KEY'] = $envKey;
            $_SERVER['APP_KEY'] = $envKey;
        }
    }

    // A stale config cache must not mask the preserved or newly generated key.
    @unlink($basePath . '/bootstrap/cache/config.php');
}

if (!file_exists($installedFlag) && !$inInstaller) {
    // Check storage structure
    $dirs = [
        '../storage',
        '../storage/app',
        '../storage/framework',
        '../storage/app/private',
        '../storage/app/public',
        '../storage/app/protected-files',
        '../storage/app/tmp',
        '../storage/framework/cache',
        '../storage/framework/sessions',
        '../storage/framework/testing',
        '../storage/framework/views',
        '../storage/logs',
    ];

    foreach ($dirs as $dir) {
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true); // 0775 is more secure than 0777
        }
    }


    // Ensure vendor exists
    if (!is_dir(__DIR__ . '/../vendor')) {
        echo "Composer dependencies missing. Please run <code>composer install</code> manually.";
        exit;
    }

    header('Location: install');
    exit;
}


// Determine if the application is in maintenance mode...
if (file_exists($maintenance = __DIR__ . '/../storage/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require __DIR__ . '/../vendor/autoload.php';

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once __DIR__ . '/../bootstrap/app.php';

$app->handleRequest(Request::capture());
