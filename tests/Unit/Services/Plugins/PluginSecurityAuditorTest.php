<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services\Plugins;

use App\Services\Plugins\PluginSecurityAuditor;
use Illuminate\Filesystem\Filesystem;
use PHPUnit\Framework\TestCase;

final class PluginSecurityAuditorTest extends TestCase
{
    private string $pluginPath;
    private Filesystem $files;
    private PluginSecurityAuditor $auditor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->files = new Filesystem();
        $this->pluginPath = sys_get_temp_dir() . '/plugin-audit-' . bin2hex(random_bytes(6));
        $this->files->ensureDirectoryExists($this->pluginPath);
        $this->auditor = new PluginSecurityAuditor($this->files);
    }

    protected function tearDown(): void
    {
        $this->files->deleteDirectory($this->pluginPath);
        parent::tearDown();
    }

    public function test_plugin_owned_table_access_is_allowed(): void
    {
        $this->write('src/Repository.php', "<?php DB::table('moneyplugin_entries')->get();");

        self::assertSame([], $this->auditor->audit($this->pluginPath, 'MoneyPlugin'));
    }

    public function test_core_table_access_is_rejected(): void
    {
        $this->write('src/Repository.php', "<?php DB::table('users')->get();");

        self::assertNotSame([], $this->auditor->audit($this->pluginPath, 'MoneyPlugin'));
    }

    public function test_plugin_model_cannot_map_to_a_core_table(): void
    {
        $this->write('src/Models/Account.php', "<?php class Account { protected \$table = 'users'; }");

        self::assertNotSame([], $this->auditor->audit($this->pluginPath, 'MoneyPlugin'));
    }

    public function test_plugin_cannot_read_core_actor_properties_directly(): void
    {
        $this->write('src/Feature.php', "<?php \$email = Auth::user()->email;");

        self::assertNotSame([], $this->auditor->audit($this->pluginPath, 'MoneyPlugin'));
    }

    public function test_migration_cannot_create_a_core_owned_table(): void
    {
        $this->write(
            'database/migrations/2026_01_01_000000_create_users.php',
            "<?php Schema::create('users', function (Blueprint \$table): void {});"
        );

        self::assertNotSame([], $this->auditor->audit($this->pluginPath, 'MoneyPlugin'));
    }

    public function test_migration_cannot_alter_an_existing_table(): void
    {
        $this->write(
            'database/migrations/2026_01_01_000000_alter_users.php',
            "<?php Schema::table('users', function (Blueprint \$table): void {});"
        );

        self::assertNotSame([], $this->auditor->audit($this->pluginPath, 'MoneyPlugin'));
    }

    public function test_plugin_migration_may_alter_its_own_table(): void
    {
        $this->write(
            'database/migrations/2026_01_01_000000_alter_entries.php',
            "<?php Schema::table('moneyplugin_entries', function (Blueprint \$table): void {});"
        );

        self::assertSame([], $this->auditor->audit($this->pluginPath, 'MoneyPlugin'));
    }

    public function test_plugin_migration_may_drop_its_own_table(): void
    {
        $this->write(
            'database/migrations/2026_01_01_000000_drop_entries.php',
            "<?php Schema::dropIfExists('moneyplugin_entries');"
        );

        self::assertSame([], $this->auditor->audit($this->pluginPath, 'MoneyPlugin'));
    }

    private function write(string $relativePath, string $contents): void
    {
        $path = $this->pluginPath . DIRECTORY_SEPARATOR . $relativePath;
        $this->files->ensureDirectoryExists(dirname($path));
        $this->files->put($path, $contents);
    }
}
