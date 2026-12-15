<?php
/**
 * © 2025 Hangzhou Domain Zones Technology Co., Ltd.,     All rights reserved.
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
 * As an alternative to GPLv3, commercial licensing is available for organizations
 * or individuals requiring proprietary usage, private modifications, or support.
 *
 * Contact: yvsoucom@gmail.com
 * GPL License: https://www.gnu.org/licenses/gpl-3.0.html
 */


namespace App\Http\Controllers;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Http\Request;
use Dotenv\Dotenv;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\Process;


class InstallController extends Controller
{
    function fixPermissions($dir)
    {
        if (!is_dir($dir))
            return;

        $items = scandir($dir);
        foreach ($items as $item) {
            if ($item === '.' || $item === '..')
                continue;

            $path = $dir . DIRECTORY_SEPARATOR . $item;
            if (is_dir($path)) {
                @chmod($path, 0775);
                $this->fixPermissions($path); // recursive
            } else {
                @chmod($path, 0664);
            }
        }
        @chmod($dir, 0775);
    }


    public function welcome()
    {

        return view('install.welcome');

    }


    public function envForm()
    {

        // Optionally clear old temp files
        array_map('unlink', glob('../storage/logs/*.log'));
        array_map('unlink', glob('../storage/framework/sessions/*'));
        array_map('unlink', glob('../storage/framework/views/*'));

        return view('install.step1');
    }

    protected function formatEnvValue(string $value): string
    {
        if (str_contains($value, "\r") || str_contains($value, "\n") || str_contains($value, "\0")) {
            throw \\Illuminate\\Validation\\ValidationException::withMessages([
                'configuration' => 'Environment values cannot contain line breaks or null bytes.',
            ]);
        }

        $escaped = str_replace(
            ['\\', '"', '$'],
            ['\\\\', '\\"', '\\$'],
            $value
        );

        return '"' . $escaped . '"';
    }
    protected function updateEnvDatabaseEngine($selectedEngine, $data): void
    {
        $dbName = (string) ($data['DB_DATABASE'] ?? '');
        if ($dbName === '.' || $dbName === '..' || preg_match('/\A[A-Za-z0-9_.-]{1,64}\z/D', $dbName) !== 1) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'db_database' => 'Database names may contain only letters, numbers, dots, underscores, and hyphens.',
            ]);
        }

        $envPath = base_path('.env');
        $content = file_get_contents($envPath);

        $blocks = [
            'mysql' => ['### MYSQL_START ###', '### MYSQL_END ###'],
            'pgsql' => ['### PGSQL_START ###', '### PGSQL_END ###'],
            'sqlite' => ['### SQLITE_START ###', '### SQLITE_END ###'],
        ];

        foreach ($blocks as $engine => [$startMarker, $endMarker]) {
            $pattern = '/(' . preg_quote($startMarker, '/') . ')(.*?)(' . preg_quote($endMarker, '/') . ')/s';
            if (!preg_match($pattern, $content, $matches)) {
                continue;
            }

            $blockContent = $matches[2];
            if ($engine === $selectedEngine) {
                $blockContent = preg_replace('/^#\s?/m', '', $blockContent);

                if ($engine === 'sqlite') {
                    $dbPath = storage_path('sqlite/' . $dbName);
                    File::ensureDirectoryExists(dirname($dbPath));
                    if (!file_exists($dbPath)) {
                        touch($dbPath);
                        chmod($dbPath, 0664);
                    }

                    $blockContent = preg_replace_callback(
                        '/^DB_DATABASE=.*$/m',
                        fn (): string => 'DB_DATABASE=' . $this->formatEnvValue($dbPath),
                        $blockContent
                    );
                } else {
                    $host = (string) (($data['DB_HOST'] ?? '') ?: '127.0.0.1');
                    $port = (string) (($data['DB_PORT'] ?? '') ?: ($engine === 'mysql' ? '3306' : '5432'));
                    $username = (string) (($data['DB_USERNAME'] ?? '') ?: ($engine === 'mysql' ? 'root' : 'postgres'));
                    $password = (string) ($data['DB_PASSWORD'] ?? '');

                    $values = [
                        'DB_HOST' => $host,
                        'DB_PORT' => $port,
                        'DB_DATABASE' => $dbName,
                        'DB_USERNAME' => $username,
                        'DB_PASSWORD' => $password,
                    ];

                    foreach ($values as $key => $value) {
                        $blockContent = preg_replace_callback(
                            '/^' . preg_quote($key, '/') . '=.*$/m',
                            fn (): string => $key . '=' . $this->formatEnvValue($value),
                            $blockContent
                        );
                    }
                }
            } else {
                $blockContent = preg_replace('/^(?!#)/m', '# ', $blockContent);
            }

            $content = preg_replace_callback(
                $pattern,
                fn (): string => $startMarker . $blockContent . $endMarker,
                $content,
                1
            );
        }

        File::put($envPath, $content);
    }


    /**
     * Rebuild the selected connection configuration after the installer updates .env.
     *
     * Laravel loads database.connections during application bootstrap; reloading dotenv
     * alone does not refresh those already-resolved configuration values.
     */
    protected function refreshDatabaseConnectionConfig(string $connection): void
    {
        if (!in_array($connection, ['mysql', 'pgsql', 'sqlite'], true)) {
            throw new \InvalidArgumentException('Unsupported installer database connection.');
        }

        $connectionConfig = Config::get("database.connections.{$connection}", []);
        if (!is_array($connectionConfig)) {
            throw new \RuntimeException("Missing database configuration for {$connection}.");
        }

        // The installer writes explicit host/database credentials, so discard any
        // previously loaded URL that could override these values.
        $connectionConfig['url'] = null;
        $connectionConfig['database'] = (string) env('DB_DATABASE');

        if ($connection === 'mysql' || $connection === 'pgsql') {
            $connectionConfig['host'] = (string) env('DB_HOST', '127.0.0.1');
            $connectionConfig['port'] = (string) env('DB_PORT', $connection === 'mysql' ? '3306' : '5432');
            $connectionConfig['username'] = (string) env('DB_USERNAME', $connection === 'mysql' ? 'root' : 'postgres');
            $connectionConfig['password'] = (string) env('DB_PASSWORD', '');
        }

        Config::set("database.connections.{$connection}", $connectionConfig);
    }

    function reloadDatabaseFromEnv(): bool
    {
        try {
            // Reload .env file
            logger("Reloading database from .env", [""]);
            $dotenv = Dotenv::createMutable(base_path());
            $dotenv->load();
            // Update Laravel config manually from env
            logger("Reloading database from .env - updating config", [""]);
            $connection = env('DB_CONNECTION', 'mysql');
            logger("Database connection type", [$connection]);
            Config::set('database.default', $connection);
            $this->refreshDatabaseConnectionConfig($connection);

            $dbName = env('DB_DATABASE');
            logger("Reloading DB connection: $connection, DB: $dbName");

            // The database itself must be provisioned by the hosting administrator.
            // The installer verifies access only; Laravel migrations create the CMS tables.
            // This avoids requiring CREATE DATABASE privileges from the web application.
            DB::purge($connection);
            DB::connection($connection)->getPdo();

            // Force Laravel to reconnect
            DB::purge($connection);
            DB::reconnect($connection);

            // Forget old DB instance
            app()->forgetInstance('db');

            // Bind fresh DatabaseManager
            app()->instance('db', app(\Illuminate\Database\DatabaseManager::class));

            // Clear caches to reload new connection if needed
            Artisan::call('config:clear');
            Artisan::call('cache:clear');

            return true;
        } catch (\Exception $e) {
            logger('Database reload failed: ' . $e->getMessage());
            return false;
        }

    }




    public function generateAppKey(): bool
    {
        try {
            $runtimeAppKey = getenv('APP_KEY');
            if ($runtimeAppKey === false || trim((string) $runtimeAppKey) === '') {
                $runtimeAppKey = $_ENV['APP_KEY'] ?? $_SERVER['APP_KEY'] ?? '';
            }

            if (is_string($runtimeAppKey) && trim($runtimeAppKey) !== '') {
                Config::set('app.key', $runtimeAppKey);
                return true;
            }

            $envPath = base_path('.env');
            if (!File::exists($envPath)) {
                return false;
            }

            $contents = File::get($envPath);
            if (preg_match('/^APP_KEY\s*=\s*([^#\r\n]*?)(?:\s+#.*)?$/m', $contents, $matches) === 1) {
                $existingKey = trim($matches[1], " \t\n\r\0\x0B\"'");
                if ($existingKey !== '') {
                    putenv('APP_KEY=' . $existingKey);
                    $_ENV['APP_KEY'] = $existingKey;
                    $_SERVER['APP_KEY'] = $existingKey;
                    Config::set('app.key', $existingKey);

                    return true;
                }
            }

            $key = 'base64:' . base64_encode(random_bytes(32));
            if (preg_match('/^APP_KEY\s*=.*$/m', $contents) === 1) {
                $contents = preg_replace('/^APP_KEY\s*=.*$/m', 'APP_KEY=' . $key, $contents, 1);
            } else {
                $contents = rtrim($contents) . PHP_EOL . 'APP_KEY=' . $key . PHP_EOL;
            }

            if (File::put($envPath, $contents, true) === false) {
                return false;
            }

            putenv('APP_KEY=' . $key);
            $_ENV['APP_KEY'] = $key;
            $_SERVER['APP_KEY'] = $key;
            Config::set('app.key', $key);

            return true;
        } catch (\Throwable $e) {
            Log::error('Failed to generate first-install APP_KEY: ' . $e->getMessage());
            return false;
        }
    }

    public function saveAdmin(Request $request)
    {

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:12', 'max:255'],
        ]);

        $this->insert_admin($validated['name'], $validated['email'], $validated['password']);
        return redirect(route('install.done'));
    }
    public function saveEnv(Request $request)
    {

        $validated = $request->validate([
            'app_name' => [
                'required',
                'string',
                'max:100',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (!is_string($value) || preg_match('/[\r\n\0]/', $value) === 1) {
                        $fail('The application name must not contain line breaks or null bytes.');
                    }
                },
            ],
            'app_url' => ['required', 'url', 'max:255'],
            'db_database' => [
                'required',
                'string',
                'max:64',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (!is_string($value)
                        || preg_match('/\A[A-Za-z0-9_.-]{1,64}\z/D', $value) !== 1
                        || in_array($value, ['.', '..'], true)) {
                        $fail('The database name contains unsupported characters.');
                    }
                },
            ],
            'db_connection' => ['required', 'in:mysql,pgsql,sqlite'],
            'db_host' => ['nullable', 'string', 'max:255', 'regex:/\A[A-Za-z0-9_.:-]{1,255}\z/D'],
            'db_port' => ['nullable', 'integer', 'between:1,65535'],
            'db_username' => ['nullable', 'string', 'max:255', 'not_regex:/[\r\n]/'],
            'db_password' => ['nullable', 'string', 'max:4096', 'not_regex:/[\r\n]/'],
            'default_lang' => ['nullable', 'in:en,zh,ja,fr'],
            'lang_set' => ['nullable', 'array', 'min:1'],
            'lang_set.*' => ['string', 'in:en,zh,ja,fr'],
        ]);


        $isAdmin = $request->boolean('is_adminsp', false);
        $isBlockBot = $request->boolean('is_blockbot', false);
        $websocket_enabled = $request->boolean('websocket_enabled', false);

        logger('Installer environment settings submitted.', [
            'app_name' => $validated['app_name'],
            'db_connection' => $validated['db_connection'],
            'db_host' => $validated['db_host'] ?? null,
            'db_database' => $validated['db_database'],
            'db_username' => $validated['db_username'] ?? null,
            'db_password_provided' => isset($validated['db_password']) && $validated['db_password'] !== '',
            'websocket_enabled' => $websocket_enabled,
        ]);



        #  file_put_contents(config_path('yvsou_example_config.php'), json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $env = File::get(base_path('.env'));
        $defaultLang = $validated['default_lang'] ?? 'en';
        $env = str_replace('APP_LOCALE=en', 'APP_LOCALE=' . $defaultLang, $env);

        $languages = $validated['lang_set'] ?? [];

        // Convert to JSON string

        if (!in_array($defaultLang, $languages)) {
            $languages[] = $defaultLang;
        }

        $commaLanguages = implode(',', $languages);


        logger("commaLanguages", [$commaLanguages]);
        $env = preg_replace(
            '/^LANGUAGESET=.*$/m',
            'LANGUAGESET=' . $commaLanguages,
            $env,
            1
        );

        // logger('env', [$env]);

        $adminstring = 'false';
        if ($isAdmin)
            $adminstring = 'true';

        $env = str_replace("ADMINHASRIGHTS=true", "ADMINHASRIGHTS=$adminstring", $env);

        $blockbotstring = 'false';
        if ($isBlockBot)
            $blockbotstring = 'true';

        $env = str_replace("BLOCKBOT=false", "BLOCKBOT=$blockbotstring ", $env);

        $websocketEnabledString = $websocket_enabled ? 'true' : 'false';
        $env = preg_replace(
            '/^WEBSOCKET_ENABLED=.*$/m',
            "WEBSOCKET_ENABLED=$websocketEnabledString",
            $env,
            1
        );


        $envData = [
            'DB_CONNECTION' => $validated['db_connection'],
            'DB_HOST' => $validated['db_host'] ?? '',
            'DB_PORT' => $validated['db_port'] ?? '',
            'DB_DATABASE' => $validated['db_database'],
            'DB_USERNAME' => $validated['db_username'] ?? '',
            'DB_PASSWORD' => $validated['db_password'] ?? '',
        ];

        $env = str_replace('APP_NAME=yvsou-cms', 'APP_NAME=' . $this->formatEnvValue($validated['app_name']), $env);
        $env = str_replace('APP_URL=http://127.0.0.1:8000', 'APP_URL=' . $this->formatEnvValue($validated['app_url']), $env);

        logger("before  put env", [""]);

        File::put(base_path('.env'), $env);
        logger("After  put env", [""]);

        $this->updateEnvDatabaseEngine($validated['db_connection'], $envData);
        logger("After  updateEnvDatabaseEngine", [""]);
        if (!$this->generateAppKey()) {
            return back()->withErrors([
                'configuration' => 'Unable to create or preserve the application encryption key. Check .env permissions.',
            ])->withInput();
        }

        if (!$this->reloadDatabaseFromEnv()) {
            return back()->withErrors([
                'configuration' => 'Unable to connect to or prepare the selected database. Check the database settings and application log.',
            ])->withInput();
        }

        $this->ClearCache();
        logger("after ClearCache", [""]);
        return view('install.step2');

    }

    function insert_admin($adminName, $adminEmail, $adminPassword)
    {
        \App\Models\User::create([
            'name' => $adminName,
            'email' => $adminEmail,
            'password' => bcrypt($adminPassword),
            'role' => "admin",
        ]);

    }


    public function showMigrate()
    {
        return view('install.migrate');
    }

    public function migrateStream()
    {
        // Retain the legacy route while directing clients to the supported migration page.
        return redirect()->route('install.migrate');
    }

    public function step3()
    {
        return view('install.step3');
    }
    public function runMigrate()
    {
        logger("Starting database migration...");

        try {
            set_time_limit(0);
            ini_set('memory_limit', '512M');

            $exitCode = Artisan::call('migrate', [
                '--path' => 'database/migrations',
                '--force' => true,
                '--step' => true,
            ]);

            $output = Artisan::output();
            logger("Migration command exited with code {$exitCode}:\n" . $output);

            if ($exitCode !== 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'Database migration failed. Review the application log for details.',
                    'output' => $output,
                ], 500);
            }

            Artisan::call('config:clear');
            Artisan::call('cache:clear');

            return response()->json([
                'success' => true,
                'redirect' => route('install.step3'),
            ]);
        } catch (\Throwable $e) {
            logger()->error("Database migration failed: " . $e->getMessage() . "\n" . $e->getTraceAsString());

            return response()->json([
                'success' => false,
                'message' => 'Database migration failed. ' . $e->getMessage(),
            ], 500);
        }
    }

    public function ClearCache(): bool
    {
        try {
            logger("ClearCache.", [""]);
            // Clear caches
            \Artisan::call('config:clear');
            \Artisan::call('cache:clear');
            \Artisan::call('route:clear');
            \Artisan::call('view:clear');
            \Artisan::call('config:cache');
            \Artisan::call('route:cache');
            //  \Artisan::call('view:cache');


        } catch (\Exception $e) {
            logger("❌ ClearCache failed: " . $e->getMessage());
            return false;
        }
        logger("ClearCache complete.");
        return true;
    }



    public function done()
    {
        abort_unless(
            Schema::hasTable('users')
                && \App\Models\User::query()->where('role', 'admin')->exists(),
            403,
            'An administrator account must exist before installation can be completed.'
        );

        $migrationExitCode = Artisan::call('migrate', ['--force' => true]);
        if ($migrationExitCode !== 0) {
            Log::error('Installation completion blocked because migrations failed.', [
                'output' => Artisan::output(),
            ]);
            abort(500, 'Database migrations must complete before installation can be finalized.');
        }

        abort_unless(
            File::put(storage_path('installed.lock'), now()) !== false,
            500,
            'Unable to write the installation marker. Check storage permissions.'
        );

        return view('install.done');
    }


}
],
            ['\\\\', '\\"', '\\

        return '"' . $escaped . '"';
    }

    protected function updateEnvDatabaseEngine($selectedEngine, $data): void
    {
        $dbName = (string) ($data['DB_DATABASE'] ?? '');
        if ($dbName === '.' || $dbName === '..' || preg_match('/\A[A-Za-z0-9_.-]{1,64}\z/D', $dbName) !== 1) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'db_database' => 'Database names may contain only letters, numbers, dots, underscores, and hyphens.',
            ]);
        }

        $envPath = base_path('.env');
        $content = file_get_contents($envPath);

        $blocks = [
            'mysql' => ['### MYSQL_START ###', '### MYSQL_END ###'],
            'pgsql' => ['### PGSQL_START ###', '### PGSQL_END ###'],
            'sqlite' => ['### SQLITE_START ###', '### SQLITE_END ###'],
        ];

        foreach ($blocks as $engine => [$startMarker, $endMarker]) {
            $pattern = '/(' . preg_quote($startMarker, '/') . ')(.*?)(' . preg_quote($endMarker, '/') . ')/s';
            if (!preg_match($pattern, $content, $matches)) {
                continue;
            }

            $blockContent = $matches[2];
            if ($engine === $selectedEngine) {
                $blockContent = preg_replace('/^#\s?/m', '', $blockContent);

                if ($engine === 'sqlite') {
                    $dbPath = storage_path('sqlite/' . $dbName);
                    File::ensureDirectoryExists(dirname($dbPath));
                    if (!file_exists($dbPath)) {
                        touch($dbPath);
                        chmod($dbPath, 0664);
                    }

                    $blockContent = preg_replace_callback(
                        '/^DB_DATABASE=.*$/m',
                        fn (): string => 'DB_DATABASE=' . $this->formatEnvValue($dbPath),
                        $blockContent
                    );
                } else {
                    $host = (string) (($data['DB_HOST'] ?? '') ?: '127.0.0.1');
                    $port = (string) (($data['DB_PORT'] ?? '') ?: ($engine === 'mysql' ? '3306' : '5432'));
                    $username = (string) (($data['DB_USERNAME'] ?? '') ?: ($engine === 'mysql' ? 'root' : 'postgres'));
                    $password = (string) ($data['DB_PASSWORD'] ?? '');

                    $values = [
                        'DB_HOST' => $host,
                        'DB_PORT' => $port,
                        'DB_DATABASE' => $dbName,
                        'DB_USERNAME' => $username,
                        'DB_PASSWORD' => $password,
                    ];

                    foreach ($values as $key => $value) {
                        $blockContent = preg_replace_callback(
                            '/^' . preg_quote($key, '/') . '=.*$/m',
                            fn (): string => $key . '=' . $this->formatEnvValue($value),
                            $blockContent
                        );
                    }
                }
            } else {
                $blockContent = preg_replace('/^(?!#)/m', '# ', $blockContent);
            }

            $content = preg_replace_callback(
                $pattern,
                fn (): string => $startMarker . $blockContent . $endMarker,
                $content,
                1
            );
        }

        File::put($envPath, $content);
    }


    /**
     * Rebuild the selected connection configuration after the installer updates .env.
     *
     * Laravel loads database.connections during application bootstrap; reloading dotenv
     * alone does not refresh those already-resolved configuration values.
     */
    protected function refreshDatabaseConnectionConfig(string $connection): void
    {
        if (!in_array($connection, ['mysql', 'pgsql', 'sqlite'], true)) {
            throw new \InvalidArgumentException('Unsupported installer database connection.');
        }

        $connectionConfig = Config::get("database.connections.{$connection}", []);
        if (!is_array($connectionConfig)) {
            throw new \RuntimeException("Missing database configuration for {$connection}.");
        }

        // The installer writes explicit host/database credentials, so discard any
        // previously loaded URL that could override these values.
        $connectionConfig['url'] = null;
        $connectionConfig['database'] = (string) env('DB_DATABASE');

        if ($connection === 'mysql' || $connection === 'pgsql') {
            $connectionConfig['host'] = (string) env('DB_HOST', '127.0.0.1');
            $connectionConfig['port'] = (string) env('DB_PORT', $connection === 'mysql' ? '3306' : '5432');
            $connectionConfig['username'] = (string) env('DB_USERNAME', $connection === 'mysql' ? 'root' : 'postgres');
            $connectionConfig['password'] = (string) env('DB_PASSWORD', '');
        }

        Config::set("database.connections.{$connection}", $connectionConfig);
    }

    function reloadDatabaseFromEnv(): bool
    {
        try {
            // Reload .env file
            logger("Reloading database from .env", [""]);
            $dotenv = Dotenv::createMutable(base_path());
            $dotenv->load();
            // Update Laravel config manually from env
            logger("Reloading database from .env - updating config", [""]);
            $connection = env('DB_CONNECTION', 'mysql');
            logger("Database connection type", [$connection]);
            Config::set('database.default', $connection);
            $this->refreshDatabaseConnectionConfig($connection);

            $dbName = env('DB_DATABASE');
            logger("Reloading DB connection: $connection, DB: $dbName");

            // The database itself must be provisioned by the hosting administrator.
            // The installer verifies access only; Laravel migrations create the CMS tables.
            // This avoids requiring CREATE DATABASE privileges from the web application.
            DB::purge($connection);
            DB::connection($connection)->getPdo();

            // Force Laravel to reconnect
            DB::purge($connection);
            DB::reconnect($connection);

            // Forget old DB instance
            app()->forgetInstance('db');

            // Bind fresh DatabaseManager
            app()->instance('db', app(\Illuminate\Database\DatabaseManager::class));

            // Clear caches to reload new connection if needed
            Artisan::call('config:clear');
            Artisan::call('cache:clear');

            return true;
        } catch (\Exception $e) {
            logger('Database reload failed: ' . $e->getMessage());
            return false;
        }

    }




    public function generateAppKey(): bool
    {
        try {
            $runtimeAppKey = getenv('APP_KEY');
            if ($runtimeAppKey === false || trim((string) $runtimeAppKey) === '') {
                $runtimeAppKey = $_ENV['APP_KEY'] ?? $_SERVER['APP_KEY'] ?? '';
            }

            if (is_string($runtimeAppKey) && trim($runtimeAppKey) !== '') {
                Config::set('app.key', $runtimeAppKey);
                return true;
            }

            $envPath = base_path('.env');
            if (!File::exists($envPath)) {
                return false;
            }

            $contents = File::get($envPath);
            if (preg_match('/^APP_KEY\s*=\s*([^#\r\n]*?)(?:\s+#.*)?$/m', $contents, $matches) === 1) {
                $existingKey = trim($matches[1], " \t\n\r\0\x0B\"'");
                if ($existingKey !== '') {
                    putenv('APP_KEY=' . $existingKey);
                    $_ENV['APP_KEY'] = $existingKey;
                    $_SERVER['APP_KEY'] = $existingKey;
                    Config::set('app.key', $existingKey);

                    return true;
                }
            }

            $key = 'base64:' . base64_encode(random_bytes(32));
            if (preg_match('/^APP_KEY\s*=.*$/m', $contents) === 1) {
                $contents = preg_replace('/^APP_KEY\s*=.*$/m', 'APP_KEY=' . $key, $contents, 1);
            } else {
                $contents = rtrim($contents) . PHP_EOL . 'APP_KEY=' . $key . PHP_EOL;
            }

            if (File::put($envPath, $contents, true) === false) {
                return false;
            }

            putenv('APP_KEY=' . $key);
            $_ENV['APP_KEY'] = $key;
            $_SERVER['APP_KEY'] = $key;
            Config::set('app.key', $key);

            return true;
        } catch (\Throwable $e) {
            Log::error('Failed to generate first-install APP_KEY: ' . $e->getMessage());
            return false;
        }
    }

    public function saveAdmin(Request $request)
    {

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:12', 'max:255'],
        ]);

        $this->insert_admin($validated['name'], $validated['email'], $validated['password']);
        return redirect(route('install.done'));
    }
    public function saveEnv(Request $request)
    {

        $validated = $request->validate([
            'app_name' => [
                'required',
                'string',
                'max:100',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (!is_string($value) || preg_match('/[\r\n\0]/', $value) === 1) {
                        $fail('The application name must not contain line breaks or null bytes.');
                    }
                },
            ],
            'app_url' => ['required', 'url', 'max:255'],
            'db_database' => [
                'required',
                'string',
                'max:64',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (!is_string($value)
                        || preg_match('/\A[A-Za-z0-9_.-]{1,64}\z/D', $value) !== 1
                        || in_array($value, ['.', '..'], true)) {
                        $fail('The database name contains unsupported characters.');
                    }
                },
            ],
            'db_connection' => ['required', 'in:mysql,pgsql,sqlite'],
            'db_host' => ['nullable', 'string', 'max:255', 'regex:/\A[A-Za-z0-9_.:-]{1,255}\z/D'],
            'db_port' => ['nullable', 'integer', 'between:1,65535'],
            'db_username' => ['nullable', 'string', 'max:255', 'not_regex:/[\r\n]/'],
            'db_password' => ['nullable', 'string', 'max:4096', 'not_regex:/[\r\n]/'],
            'default_lang' => ['nullable', 'in:en,zh,ja,fr'],
            'lang_set' => ['nullable', 'array', 'min:1'],
            'lang_set.*' => ['string', 'in:en,zh,ja,fr'],
        ]);


        $isAdmin = $request->boolean('is_adminsp', false);
        $isBlockBot = $request->boolean('is_blockbot', false);
        $websocket_enabled = $request->boolean('websocket_enabled', false);

        logger('Installer environment settings submitted.', [
            'app_name' => $validated['app_name'],
            'db_connection' => $validated['db_connection'],
            'db_host' => $validated['db_host'] ?? null,
            'db_database' => $validated['db_database'],
            'db_username' => $validated['db_username'] ?? null,
            'db_password_provided' => isset($validated['db_password']) && $validated['db_password'] !== '',
            'websocket_enabled' => $websocket_enabled,
        ]);



        #  file_put_contents(config_path('yvsou_example_config.php'), json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $env = File::get(base_path('.env'));
        $defaultLang = $validated['default_lang'] ?? 'en';
        $env = str_replace('APP_LOCALE=en', 'APP_LOCALE=' . $defaultLang, $env);

        $languages = $validated['lang_set'] ?? [];

        // Convert to JSON string

        if (!in_array($defaultLang, $languages)) {
            $languages[] = $defaultLang;
        }

        $commaLanguages = implode(',', $languages);


        logger("commaLanguages", [$commaLanguages]);
        $env = preg_replace(
            '/^LANGUAGESET=.*$/m',
            'LANGUAGESET=' . $commaLanguages,
            $env,
            1
        );

        // logger('env', [$env]);

        $adminstring = 'false';
        if ($isAdmin)
            $adminstring = 'true';

        $env = str_replace("ADMINHASRIGHTS=true", "ADMINHASRIGHTS=$adminstring", $env);

        $blockbotstring = 'false';
        if ($isBlockBot)
            $blockbotstring = 'true';

        $env = str_replace("BLOCKBOT=false", "BLOCKBOT=$blockbotstring ", $env);

        $websocketEnabledString = $websocket_enabled ? 'true' : 'false';
        $env = preg_replace(
            '/^WEBSOCKET_ENABLED=.*$/m',
            "WEBSOCKET_ENABLED=$websocketEnabledString",
            $env,
            1
        );


        $envData = [
            'DB_CONNECTION' => $validated['db_connection'],
            'DB_HOST' => $validated['db_host'] ?? '',
            'DB_PORT' => $validated['db_port'] ?? '',
            'DB_DATABASE' => $validated['db_database'],
            'DB_USERNAME' => $validated['db_username'] ?? '',
            'DB_PASSWORD' => $validated['db_password'] ?? '',
        ];

        $env = str_replace('APP_NAME=yvsou-cms', 'APP_NAME=' . $this->formatEnvValue($validated['app_name']), $env);
        $env = str_replace('APP_URL=http://127.0.0.1:8000', 'APP_URL=' . $this->formatEnvValue($validated['app_url']), $env);

        logger("before  put env", [""]);

        File::put(base_path('.env'), $env);
        logger("After  put env", [""]);

        $this->updateEnvDatabaseEngine($validated['db_connection'], $envData);
        logger("After  updateEnvDatabaseEngine", [""]);
        if (!$this->generateAppKey()) {
            return back()->withErrors([
                'configuration' => 'Unable to create or preserve the application encryption key. Check .env permissions.',
            ])->withInput();
        }

        if (!$this->reloadDatabaseFromEnv()) {
            return back()->withErrors([
                'configuration' => 'Unable to connect to or prepare the selected database. Check the database settings and application log.',
            ])->withInput();
        }

        $this->ClearCache();
        logger("after ClearCache", [""]);
        return view('install.step2');

    }

    function insert_admin($adminName, $adminEmail, $adminPassword)
    {
        \App\Models\User::create([
            'name' => $adminName,
            'email' => $adminEmail,
            'password' => bcrypt($adminPassword),
            'role' => "admin",
        ]);

    }


    public function showMigrate()
    {
        return view('install.migrate');
    }

    public function migrateStream()
    {
        // Retain the legacy route while directing clients to the supported migration page.
        return redirect()->route('install.migrate');
    }

    public function step3()
    {
        return view('install.step3');
    }
    public function runMigrate()
    {
        logger("Starting database migration...");

        try {
            set_time_limit(0);
            ini_set('memory_limit', '512M');

            $exitCode = Artisan::call('migrate', [
                '--path' => 'database/migrations',
                '--force' => true,
                '--step' => true,
            ]);

            $output = Artisan::output();
            logger("Migration command exited with code {$exitCode}:\n" . $output);

            if ($exitCode !== 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'Database migration failed. Review the application log for details.',
                    'output' => $output,
                ], 500);
            }

            Artisan::call('config:clear');
            Artisan::call('cache:clear');

            return response()->json([
                'success' => true,
                'redirect' => route('install.step3'),
            ]);
        } catch (\Throwable $e) {
            logger()->error("Database migration failed: " . $e->getMessage() . "\n" . $e->getTraceAsString());

            return response()->json([
                'success' => false,
                'message' => 'Database migration failed. ' . $e->getMessage(),
            ], 500);
        }
    }

    public function ClearCache(): bool
    {
        try {
            logger("ClearCache.", [""]);
            // Clear caches
            \Artisan::call('config:clear');
            \Artisan::call('cache:clear');
            \Artisan::call('route:clear');
            \Artisan::call('view:clear');
            \Artisan::call('config:cache');
            \Artisan::call('route:cache');
            //  \Artisan::call('view:cache');


        } catch (\Exception $e) {
            logger("❌ ClearCache failed: " . $e->getMessage());
            return false;
        }
        logger("ClearCache complete.");
        return true;
    }



    public function done()
    {
        abort_unless(
            Schema::hasTable('users')
                && \App\Models\User::query()->where('role', 'admin')->exists(),
            403,
            'An administrator account must exist before installation can be completed.'
        );

        $migrationExitCode = Artisan::call('migrate', ['--force' => true]);
        if ($migrationExitCode !== 0) {
            Log::error('Installation completion blocked because migrations failed.', [
                'output' => Artisan::output(),
            ]);
            abort(500, 'Database migrations must complete before installation can be finalized.');
        }

        abort_unless(
            File::put(storage_path('installed.lock'), now()) !== false,
            500,
            'Unable to write the installation marker. Check storage permissions.'
        );

        return view('install.done');
    }


}
],
            $value
        );

        return '"' . $escaped . '"';
    }

    protected function updateEnvDatabaseEngine($selectedEngine, $data): void
    {
        $dbName = (string) ($data['DB_DATABASE'] ?? '');
        if ($dbName === '.' || $dbName === '..' || preg_match('/\A[A-Za-z0-9_.-]{1,64}\z/D', $dbName) !== 1) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'db_database' => 'Database names may contain only letters, numbers, dots, underscores, and hyphens.',
            ]);
        }

        $envPath = base_path('.env');
        $content = file_get_contents($envPath);

        $blocks = [
            'mysql' => ['### MYSQL_START ###', '### MYSQL_END ###'],
            'pgsql' => ['### PGSQL_START ###', '### PGSQL_END ###'],
            'sqlite' => ['### SQLITE_START ###', '### SQLITE_END ###'],
        ];

        foreach ($blocks as $engine => [$startMarker, $endMarker]) {
            $pattern = '/(' . preg_quote($startMarker, '/') . ')(.*?)(' . preg_quote($endMarker, '/') . ')/s';
            if (!preg_match($pattern, $content, $matches)) {
                continue;
            }

            $blockContent = $matches[2];
            if ($engine === $selectedEngine) {
                $blockContent = preg_replace('/^#\s?/m', '', $blockContent);

                if ($engine === 'sqlite') {
                    $dbPath = storage_path('sqlite/' . $dbName);
                    File::ensureDirectoryExists(dirname($dbPath));
                    if (!file_exists($dbPath)) {
                        touch($dbPath);
                        chmod($dbPath, 0664);
                    }

                    $blockContent = preg_replace_callback(
                        '/^DB_DATABASE=.*$/m',
                        fn (): string => 'DB_DATABASE=' . $this->formatEnvValue($dbPath),
                        $blockContent
                    );
                } else {
                    $host = (string) (($data['DB_HOST'] ?? '') ?: '127.0.0.1');
                    $port = (string) (($data['DB_PORT'] ?? '') ?: ($engine === 'mysql' ? '3306' : '5432'));
                    $username = (string) (($data['DB_USERNAME'] ?? '') ?: ($engine === 'mysql' ? 'root' : 'postgres'));
                    $password = (string) ($data['DB_PASSWORD'] ?? '');

                    $values = [
                        'DB_HOST' => $host,
                        'DB_PORT' => $port,
                        'DB_DATABASE' => $dbName,
                        'DB_USERNAME' => $username,
                        'DB_PASSWORD' => $password,
                    ];

                    foreach ($values as $key => $value) {
                        $blockContent = preg_replace_callback(
                            '/^' . preg_quote($key, '/') . '=.*$/m',
                            fn (): string => $key . '=' . $this->formatEnvValue($value),
                            $blockContent
                        );
                    }
                }
            } else {
                $blockContent = preg_replace('/^(?!#)/m', '# ', $blockContent);
            }

            $content = preg_replace_callback(
                $pattern,
                fn (): string => $startMarker . $blockContent . $endMarker,
                $content,
                1
            );
        }

        File::put($envPath, $content);
    }


    /**
     * Rebuild the selected connection configuration after the installer updates .env.
     *
     * Laravel loads database.connections during application bootstrap; reloading dotenv
     * alone does not refresh those already-resolved configuration values.
     */
    protected function refreshDatabaseConnectionConfig(string $connection): void
    {
        if (!in_array($connection, ['mysql', 'pgsql', 'sqlite'], true)) {
            throw new \InvalidArgumentException('Unsupported installer database connection.');
        }

        $connectionConfig = Config::get("database.connections.{$connection}", []);
        if (!is_array($connectionConfig)) {
            throw new \RuntimeException("Missing database configuration for {$connection}.");
        }

        // The installer writes explicit host/database credentials, so discard any
        // previously loaded URL that could override these values.
        $connectionConfig['url'] = null;
        $connectionConfig['database'] = (string) env('DB_DATABASE');

        if ($connection === 'mysql' || $connection === 'pgsql') {
            $connectionConfig['host'] = (string) env('DB_HOST', '127.0.0.1');
            $connectionConfig['port'] = (string) env('DB_PORT', $connection === 'mysql' ? '3306' : '5432');
            $connectionConfig['username'] = (string) env('DB_USERNAME', $connection === 'mysql' ? 'root' : 'postgres');
            $connectionConfig['password'] = (string) env('DB_PASSWORD', '');
        }

        Config::set("database.connections.{$connection}", $connectionConfig);
    }

    function reloadDatabaseFromEnv(): bool
    {
        try {
            // Reload .env file
            logger("Reloading database from .env", [""]);
            $dotenv = Dotenv::createMutable(base_path());
            $dotenv->load();
            // Update Laravel config manually from env
            logger("Reloading database from .env - updating config", [""]);
            $connection = env('DB_CONNECTION', 'mysql');
            logger("Database connection type", [$connection]);
            Config::set('database.default', $connection);
            $this->refreshDatabaseConnectionConfig($connection);

            $dbName = env('DB_DATABASE');
            logger("Reloading DB connection: $connection, DB: $dbName");

            // The database itself must be provisioned by the hosting administrator.
            // The installer verifies access only; Laravel migrations create the CMS tables.
            // This avoids requiring CREATE DATABASE privileges from the web application.
            DB::purge($connection);
            DB::connection($connection)->getPdo();

            // Force Laravel to reconnect
            DB::purge($connection);
            DB::reconnect($connection);

            // Forget old DB instance
            app()->forgetInstance('db');

            // Bind fresh DatabaseManager
            app()->instance('db', app(\Illuminate\Database\DatabaseManager::class));

            // Clear caches to reload new connection if needed
            Artisan::call('config:clear');
            Artisan::call('cache:clear');

            return true;
        } catch (\Exception $e) {
            logger('Database reload failed: ' . $e->getMessage());
            return false;
        }

    }




    public function generateAppKey(): bool
    {
        try {
            $runtimeAppKey = getenv('APP_KEY');
            if ($runtimeAppKey === false || trim((string) $runtimeAppKey) === '') {
                $runtimeAppKey = $_ENV['APP_KEY'] ?? $_SERVER['APP_KEY'] ?? '';
            }

            if (is_string($runtimeAppKey) && trim($runtimeAppKey) !== '') {
                Config::set('app.key', $runtimeAppKey);
                return true;
            }

            $envPath = base_path('.env');
            if (!File::exists($envPath)) {
                return false;
            }

            $contents = File::get($envPath);
            if (preg_match('/^APP_KEY\s*=\s*([^#\r\n]*?)(?:\s+#.*)?$/m', $contents, $matches) === 1) {
                $existingKey = trim($matches[1], " \t\n\r\0\x0B\"'");
                if ($existingKey !== '') {
                    putenv('APP_KEY=' . $existingKey);
                    $_ENV['APP_KEY'] = $existingKey;
                    $_SERVER['APP_KEY'] = $existingKey;
                    Config::set('app.key', $existingKey);

                    return true;
                }
            }

            $key = 'base64:' . base64_encode(random_bytes(32));
            if (preg_match('/^APP_KEY\s*=.*$/m', $contents) === 1) {
                $contents = preg_replace('/^APP_KEY\s*=.*$/m', 'APP_KEY=' . $key, $contents, 1);
            } else {
                $contents = rtrim($contents) . PHP_EOL . 'APP_KEY=' . $key . PHP_EOL;
            }

            if (File::put($envPath, $contents, true) === false) {
                return false;
            }

            putenv('APP_KEY=' . $key);
            $_ENV['APP_KEY'] = $key;
            $_SERVER['APP_KEY'] = $key;
            Config::set('app.key', $key);

            return true;
        } catch (\Throwable $e) {
            Log::error('Failed to generate first-install APP_KEY: ' . $e->getMessage());
            return false;
        }
    }

    public function saveAdmin(Request $request)
    {

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:12', 'max:255'],
        ]);

        $this->insert_admin($validated['name'], $validated['email'], $validated['password']);
        return redirect(route('install.done'));
    }
    public function saveEnv(Request $request)
    {

        $validated = $request->validate([
            'app_name' => [
                'required',
                'string',
                'max:100',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (!is_string($value) || preg_match('/[\r\n\0]/', $value) === 1) {
                        $fail('The application name must not contain line breaks or null bytes.');
                    }
                },
            ],
            'app_url' => ['required', 'url', 'max:255'],
            'db_database' => [
                'required',
                'string',
                'max:64',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (!is_string($value)
                        || preg_match('/\A[A-Za-z0-9_.-]{1,64}\z/D', $value) !== 1
                        || in_array($value, ['.', '..'], true)) {
                        $fail('The database name contains unsupported characters.');
                    }
                },
            ],
            'db_connection' => ['required', 'in:mysql,pgsql,sqlite'],
            'db_host' => ['nullable', 'string', 'max:255', 'regex:/\A[A-Za-z0-9_.:-]{1,255}\z/D'],
            'db_port' => ['nullable', 'integer', 'between:1,65535'],
            'db_username' => ['nullable', 'string', 'max:255', 'not_regex:/[\r\n]/'],
            'db_password' => ['nullable', 'string', 'max:4096', 'not_regex:/[\r\n]/'],
            'default_lang' => ['nullable', 'in:en,zh,ja,fr'],
            'lang_set' => ['nullable', 'array', 'min:1'],
            'lang_set.*' => ['string', 'in:en,zh,ja,fr'],
        ]);


        $isAdmin = $request->boolean('is_adminsp', false);
        $isBlockBot = $request->boolean('is_blockbot', false);
        $websocket_enabled = $request->boolean('websocket_enabled', false);

        logger('Installer environment settings submitted.', [
            'app_name' => $validated['app_name'],
            'db_connection' => $validated['db_connection'],
            'db_host' => $validated['db_host'] ?? null,
            'db_database' => $validated['db_database'],
            'db_username' => $validated['db_username'] ?? null,
            'db_password_provided' => isset($validated['db_password']) && $validated['db_password'] !== '',
            'websocket_enabled' => $websocket_enabled,
        ]);



        #  file_put_contents(config_path('yvsou_example_config.php'), json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $env = File::get(base_path('.env'));
        $defaultLang = $validated['default_lang'] ?? 'en';
        $env = str_replace('APP_LOCALE=en', 'APP_LOCALE=' . $defaultLang, $env);

        $languages = $validated['lang_set'] ?? [];

        // Convert to JSON string

        if (!in_array($defaultLang, $languages)) {
            $languages[] = $defaultLang;
        }

        $commaLanguages = implode(',', $languages);


        logger("commaLanguages", [$commaLanguages]);
        $env = preg_replace(
            '/^LANGUAGESET=.*$/m',
            'LANGUAGESET=' . $commaLanguages,
            $env,
            1
        );

        // logger('env', [$env]);

        $adminstring = 'false';
        if ($isAdmin)
            $adminstring = 'true';

        $env = str_replace("ADMINHASRIGHTS=true", "ADMINHASRIGHTS=$adminstring", $env);

        $blockbotstring = 'false';
        if ($isBlockBot)
            $blockbotstring = 'true';

        $env = str_replace("BLOCKBOT=false", "BLOCKBOT=$blockbotstring ", $env);

        $websocketEnabledString = $websocket_enabled ? 'true' : 'false';
        $env = preg_replace(
            '/^WEBSOCKET_ENABLED=.*$/m',
            "WEBSOCKET_ENABLED=$websocketEnabledString",
            $env,
            1
        );


        $envData = [
            'DB_CONNECTION' => $validated['db_connection'],
            'DB_HOST' => $validated['db_host'] ?? '',
            'DB_PORT' => $validated['db_port'] ?? '',
            'DB_DATABASE' => $validated['db_database'],
            'DB_USERNAME' => $validated['db_username'] ?? '',
            'DB_PASSWORD' => $validated['db_password'] ?? '',
        ];

        $env = str_replace('APP_NAME=yvsou-cms', 'APP_NAME=' . $this->formatEnvValue($validated['app_name']), $env);
        $env = str_replace('APP_URL=http://127.0.0.1:8000', 'APP_URL=' . $this->formatEnvValue($validated['app_url']), $env);

        logger("before  put env", [""]);

        File::put(base_path('.env'), $env);
        logger("After  put env", [""]);

        $this->updateEnvDatabaseEngine($validated['db_connection'], $envData);
        logger("After  updateEnvDatabaseEngine", [""]);
        if (!$this->generateAppKey()) {
            return back()->withErrors([
                'configuration' => 'Unable to create or preserve the application encryption key. Check .env permissions.',
            ])->withInput();
        }

        if (!$this->reloadDatabaseFromEnv()) {
            return back()->withErrors([
                'configuration' => 'Unable to connect to or prepare the selected database. Check the database settings and application log.',
            ])->withInput();
        }

        $this->ClearCache();
        logger("after ClearCache", [""]);
        return view('install.step2');

    }

    function insert_admin($adminName, $adminEmail, $adminPassword)
    {
        \App\Models\User::create([
            'name' => $adminName,
            'email' => $adminEmail,
            'password' => bcrypt($adminPassword),
            'role' => "admin",
        ]);

    }


    public function showMigrate()
    {
        return view('install.migrate');
    }

    public function migrateStream()
    {
        // Retain the legacy route while directing clients to the supported migration page.
        return redirect()->route('install.migrate');
    }

    public function step3()
    {
        return view('install.step3');
    }
    public function runMigrate()
    {
        logger("Starting database migration...");

        try {
            set_time_limit(0);
            ini_set('memory_limit', '512M');

            $exitCode = Artisan::call('migrate', [
                '--path' => 'database/migrations',
                '--force' => true,
                '--step' => true,
            ]);

            $output = Artisan::output();
            logger("Migration command exited with code {$exitCode}:\n" . $output);

            if ($exitCode !== 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'Database migration failed. Review the application log for details.',
                    'output' => $output,
                ], 500);
            }

            Artisan::call('config:clear');
            Artisan::call('cache:clear');

            return response()->json([
                'success' => true,
                'redirect' => route('install.step3'),
            ]);
        } catch (\Throwable $e) {
            logger()->error("Database migration failed: " . $e->getMessage() . "\n" . $e->getTraceAsString());

            return response()->json([
                'success' => false,
                'message' => 'Database migration failed. ' . $e->getMessage(),
            ], 500);
        }
    }

    public function ClearCache(): bool
    {
        try {
            logger("ClearCache.", [""]);
            // Clear caches
            \Artisan::call('config:clear');
            \Artisan::call('cache:clear');
            \Artisan::call('route:clear');
            \Artisan::call('view:clear');
            \Artisan::call('config:cache');
            \Artisan::call('route:cache');
            //  \Artisan::call('view:cache');


        } catch (\Exception $e) {
            logger("❌ ClearCache failed: " . $e->getMessage());
            return false;
        }
        logger("ClearCache complete.");
        return true;
    }



    public function done()
    {
        abort_unless(
            Schema::hasTable('users')
                && \App\Models\User::query()->where('role', 'admin')->exists(),
            403,
            'An administrator account must exist before installation can be completed.'
        );

        $migrationExitCode = Artisan::call('migrate', ['--force' => true]);
        if ($migrationExitCode !== 0) {
            Log::error('Installation completion blocked because migrations failed.', [
                'output' => Artisan::output(),
            ]);
            abort(500, 'Database migrations must complete before installation can be finalized.');
        }

        abort_unless(
            File::put(storage_path('installed.lock'), now()) !== false,
            500,
            'Unable to write the installation marker. Check storage permissions.'
        );

        return view('install.done');
    }


}
