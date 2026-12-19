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
use Illuminate\Support\Facades\Hash;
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

        return view('install.step1');
    }

    protected function formatEnvValue(string $value): string
    {
        if (str_contains($value, "\r") || str_contains($value, "\n") || str_contains($value, "\0")) {
            throw \Illuminate\Validation\ValidationException::withMessages([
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

    protected function updateEnvDatabaseEngine($selectedEngine, $data, ?string $content = null): string
    {
        $dbName = (string) ($data['DB_DATABASE'] ?? '');
        if ($dbName === '.' || $dbName === '..' || preg_match('/\A[A-Za-z0-9_.-]{1,64}\z/D', $dbName) !== 1) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'db_database' => 'Database names may contain only letters, numbers, dots, underscores, and hyphens.',
            ]);
        }

        if ($content === null) {
            $content = file_get_contents(base_path('.env'));
        }
        if ($content === false) {
            throw new \RuntimeException('Unable to read the environment configuration.');
        }

        $blocks = [
            'mysql' => ['### MYSQL_START ###', '### MYSQL_END ###'],
            'pgsql' => ['### PGSQL_START ###', '### PGSQL_END ###'],
            'sqlite' => ['### SQLITE_START ###', '### SQLITE_END ###'],
        ];

        if (!array_key_exists($selectedEngine, $blocks)) {
            throw new \InvalidArgumentException('Unsupported installer database connection.');
        }


        // Support existing .env files that do not use the env.example marker blocks.
        // This is also useful for minimal deployments and CI-created environments.
        $hasAllBlocks = true;
        foreach ($blocks as [$startMarker, $endMarker]) {
            if (!str_contains($content, $startMarker) || !str_contains($content, $endMarker)) {
                $hasAllBlocks = false;
                break;
            }
        }

        if (!$hasAllBlocks) {
            $values = [
                'DB_CONNECTION' => $selectedEngine,
            ];

            if ($selectedEngine === 'sqlite') {
                $dbPath = storage_path('sqlite/' . $dbName);
                $directory = dirname($dbPath);
                File::ensureDirectoryExists($directory);
                if (!is_dir($directory) || !is_writable($directory)) {
                    throw new \RuntimeException('The SQLite database directory is not writable.');
                }
                $values['DB_DATABASE'] = $dbPath;
            } else {
                $values += [
                    'DB_HOST' => (string) (($data['DB_HOST'] ?? '') ?: '127.0.0.1'),
                    'DB_PORT' => (string) (($data['DB_PORT'] ?? '') ?: ($selectedEngine === 'mysql' ? '3306' : '5432')),
                    'DB_DATABASE' => $dbName,
                    'DB_USERNAME' => (string) (($data['DB_USERNAME'] ?? '') ?: ($selectedEngine === 'mysql' ? 'root' : 'postgres')),
                    'DB_PASSWORD' => (string) ($data['DB_PASSWORD'] ?? ''),
                ];
            }

            $content = preg_replace('/^(?:DB_CONNECTION|DB_HOST|DB_PORT|DB_DATABASE|DB_USERNAME|DB_PASSWORD)=.*(?:\R|$)/m', '', $content);
            $lines = [];
            foreach ($values as $key => $value) {
                $lines[] = $key . '=' . $this->formatEnvValue((string) $value);
            }

            return rtrim($content) . PHP_EOL . implode(PHP_EOL, $lines) . PHP_EOL;
        }

        foreach ($blocks as $engine => [$startMarker, $endMarker]) {
            $pattern = '/(' . preg_quote($startMarker, '/') . ')(.*?)(' . preg_quote($endMarker, '/') . ')/s';
            if (!preg_match($pattern, $content, $matches)) {
                throw new \RuntimeException("Missing {$engine} environment configuration block.");
            }

            $blockContent = $matches[2];
            if ($engine === $selectedEngine) {
                $blockContent = preg_replace('/^#\s?/m', '', $blockContent);

                if ($engine === 'sqlite') {
                    $dbPath = storage_path('sqlite/' . $dbName);
                    $directory = dirname($dbPath);
                    File::ensureDirectoryExists($directory);
                    if (!is_dir($directory) || !is_writable($directory)) {
                        throw new \RuntimeException('The SQLite database directory is not writable.');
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

        return $content;
    }

    /**
     * Replace .env atomically so a failed write cannot leave a truncated file.
     */
    protected function writeEnvAtomically(string $content): void
    {
        $envPath = base_path('.env');
        $directory = dirname($envPath);

        // The environment file contains APP_KEY, database credentials, and other
        // deployment secrets. Never follow a pre-existing symlink or preserve
        // permissive modes from an older installer-created file.
        if (is_link($envPath) || (file_exists($envPath) && !is_file($envPath))) {
            throw new \RuntimeException('Environment configuration path is unsafe.');
        }

        $temporaryPath = $directory . DIRECTORY_SEPARATOR . '.env.' . bin2hex(random_bytes(8)) . '.tmp';
        $handle = null;

        try {
            // Exclusive creation prevents a pre-created path or symlink from
            // redirecting the write. Restrict access before writing any secrets.
            $handle = @fopen($temporaryPath, 'x+b');
            if ($handle === false) {
                throw new \RuntimeException('Unable to create temporary environment configuration.');
            }

            if (!@chmod($temporaryPath, 0600)) {
                throw new \RuntimeException('Unable to secure temporary environment configuration.');
            }

            $length = strlen($content);
            $offset = 0;
            while ($offset < $length) {
                $written = fwrite($handle, substr($content, $offset));
                if ($written === false || $written === 0) {
                    throw new \RuntimeException('Unable to write temporary environment configuration.');
                }
                $offset += $written;
            }

            if (!fflush($handle)) {
                throw new \RuntimeException('Unable to flush temporary environment configuration.');
            }

            if (function_exists('fsync') && !fsync($handle)) {
                throw new \RuntimeException('Unable to synchronize temporary environment configuration.');
            }

            fclose($handle);
            $handle = null;

            if (!@rename($temporaryPath, $envPath)) {
                throw new \RuntimeException('Unable to replace environment configuration.');
            }
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }

            if (is_file($temporaryPath)) {
                @unlink($temporaryPath);
            }
        }
    }


    /**
     * Rebuild the selected connection configuration after the installer updates .env.
     *
     * Reloading dotenv does not refresh database.connections values already loaded
     * during Laravel application bootstrap.
     */
    protected function refreshDatabaseConnectionConfig(string $connection): void
    {
        if (!in_array($connection, ['mysql', 'pgsql', 'sqlite'], true)) {
            throw \InvalidArgumentException('Unsupported installer database connection.');
        }

        $connectionConfig = Config::get("database.connections.{$connection}", []);
        if (!is_array($connectionConfig)) {
            throw \RuntimeException("Missing database configuration for {$connection}.");
        }

        // Explicit installer values take precedence over a previously loaded DB_URL.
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





    /**
     * Restrict the existing environment file before any early return. It may
     * contain database credentials even when APP_KEY is supplied externally.
     */
    protected function secureExistingEnvFile(): void
    {
        $envPath = base_path('.env');

        if (is_link($envPath) || (file_exists($envPath) && !is_file($envPath))) {
            throw new \RuntimeException('Environment configuration path is unsafe.');
        }

        if (is_file($envPath) && !@chmod($envPath, 0600)) {
            throw new \RuntimeException('Unable to secure environment configuration permissions.');
        }
    }

    public function generateAppKey(): bool
    {
        try {
            $this->secureExistingEnvFile();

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

            $this->writeEnvAtomically($contents);

            putenv('APP_KEY=' . $key);
            $_ENV['APP_KEY'] = $key;
            $_SERVER['APP_KEY'] = $key;
            Config::set('app.key', $key);

            return true;
        } catch (\Throwable $e) {
            Log::error('Failed to generate first-install APP_KEY.', ['exception_class' => get_class($e)]);
            return false;
        }
    }

    public function saveAdmin(Request $request)
    {
        abort_unless(
            Schema::hasTable('users'),
            409,
            'Database migrations must complete before creating an administrator account.'
        );

        // If account creation succeeded but writing installed.lock failed, allow
        // the same administrator to safely resume installation with their password.
        $existingAdmin = \App\Models\User::query()->where('role', 'admin')->first();
        if ($existingAdmin) {
            if (
                hash_equals((string) $existingAdmin->email, (string) $request->input('email'))
                && is_string($request->input('password'))
                && Hash::check($request->input('password'), $existingAdmin->password)
            ) {
                // Rotate the session after proving administrator ownership to
                // prevent a pre-authentication session identifier being reused.
                $request->session()->regenerate();
                $request->session()->put('installer.admin_verified', true);

                return redirect()->route('install.done');
            }

            abort(409, 'An administrator account already exists. Use that account to resume installation.');
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:12', 'max:255', 'confirmed'],
        ]);

        DB::transaction(function () use ($validated): void {
            $this->insert_admin($validated['name'], $validated['email'], $validated['password']);
        });

        // Rotate the session before granting the installer verification state.
        $request->session()->regenerate();
        $request->session()->put('installer.admin_verified', true);

        return redirect()->route('install.done');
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
            'deployment_mode' => ['sometimes', 'required', 'in:web,headless,both'],
            'db_host' => ['nullable', 'string', 'max:255', 'regex:/\A[A-Za-z0-9_.:-]{1,255}\z/D'],
            'db_port' => ['nullable', 'integer', 'between:1,65535'],
            'db_username' => ['nullable', 'string', 'max:255', 'not_regex:/[\r\n]/'],
            'db_password' => ['nullable', 'string', 'max:4096', 'not_regex:/[\r\n]/'],
            'default_lang' => ['nullable', 'in:en,zh,ja,fr'],
            'lang_set' => ['nullable', 'array', 'min:1'],
            'lang_set.*' => ['string', 'in:en,zh,ja,fr'],
        ]);


        $deploymentMode = $validated['deployment_mode'] ?? 'both';
        Config::set('cms.deployment_mode', $deploymentMode);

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
        $env = preg_replace('/^APP_LOCALE=.*$/m', 'APP_LOCALE=' . $defaultLang, $env, 1);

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

        $env = preg_replace('/^ADMINHASRIGHTS=.*$/m', "ADMINHASRIGHTS=$adminstring", $env, 1);

        $blockbotstring = 'false';
        if ($isBlockBot)
            $blockbotstring = 'true';

        $env = preg_replace('/^BLOCKBOT=.*$/m', "BLOCKBOT=$blockbotstring", $env, 1);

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

        $env = preg_replace('/^APP_NAME=.*$/m', 'APP_NAME=' . $this->formatEnvValue($validated['app_name']), $env, 1);
        $env = preg_replace('/^APP_URL=.*$/m', 'APP_URL=' . $this->formatEnvValue($validated['app_url']), $env, 1);

        // Persist the selected interface/API exposure mode for subsequent requests.
        if (preg_match('/^CMS_DEPLOYMENT_MODE=.*$/m', $env) === 1) {
            $env = preg_replace('/^CMS_DEPLOYMENT_MODE=.*$/m', 'CMS_DEPLOYMENT_MODE=' . $deploymentMode, $env, 1);
        } else {
            $env = rtrim($env) . PHP_EOL . 'CMS_DEPLOYMENT_MODE=' . $deploymentMode . PHP_EOL;
        }

        logger("before  put env", [""]);

        try {
            $env = $this->updateEnvDatabaseEngine($validated['db_connection'], $envData, $env);
            $this->writeEnvAtomically($env);

            if ($validated['db_connection'] === 'sqlite') {
                $sqlitePath = storage_path('sqlite/' . $validated['db_database']);
                if (!file_exists($sqlitePath) && !@touch($sqlitePath)) {
                    throw new \RuntimeException('Unable to create the SQLite database file.');
                }
                if (!is_file($sqlitePath) || !is_readable($sqlitePath) || !is_writable($sqlitePath)) {
                    throw new \RuntimeException('The SQLite database file must be readable and writable.');
                }
                @chmod($sqlitePath, 0664);
            }
        } catch (\Throwable $e) {
            Log::error('Unable to persist installer environment configuration.', [
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);

            return back()->withErrors([
                'configuration' => 'Unable to save the environment configuration. Check file and directory permissions.',
            ])->withInput();
        }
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
                'message' => 'Database migration failed. Review the application log for details.',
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



    public function showCompletion(Request $request)
    {
        abort_unless(
            $request->session()->get('installer.admin_verified') === true,
            403,
            'Administrator verification is required before installation can be completed.'
        );

        return view('install.finalizing');
    }

    public function done(Request $request)
    {
        abort_unless(
            $request->session()->get('installer.admin_verified') === true,
            403,
            'Administrator verification is required before installation can be completed.'
        );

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

        $request->session()->forget('installer.admin_verified');

        return view('install.done', [
            'deploymentMode' => config('cms.deployment_mode', 'both'),
        ]);
    }


}
