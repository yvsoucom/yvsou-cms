<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\PluginSecurityAuditor;
use Tests\TestCase;

final class PluginSecurityAuditorTest extends TestCase
{
    private string $pluginPath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pluginPath = sys_get_temp_dir() . '/plugin-audit-' . bin2hex(random_bytes(6));
        mkdir($this->pluginPath, 0777, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->pluginPath . '/*') ?: [] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        if (is_dir($this->pluginPath)) {
            rmdir($this->pluginPath);
        }
        parent::tearDown();
    }

    public function test_direct_core_database_facade_access_fails_audit(): void
    {
        file_put_contents($this->pluginPath . '/Unsafe.php', "<?php\nDB::table('users')->get();\n");

        $result = app(PluginSecurityAuditor::class)->audit($this->pluginPath);

        self::assertFalse($result['passed']);
        self::assertSame('core.database.direct-access', $result['findings'][0]['rule']);
    }

    public function test_core_service_usage_passes_audit(): void
    {
        file_put_contents(
            $this->pluginPath . '/Safe.php',
            "<?php\napp(\\App\\Services\\PostAccessService::class)->canView(\$post);\n"
        );

        $result = app(PluginSecurityAuditor::class)->audit($this->pluginPath);

        self::assertTrue($result['passed']);
        self::assertSame([], $result['findings']);
    }

    public function test_container_database_resolution_fails_audit(): void
    {
        file_put_contents($this->pluginPath . '/Unsafe.php', "<?php\\napp('db')->table('users')->get();\\n");

        $result = app(PluginSecurityAuditor::class)->audit($this->pluginPath);

        self::assertFalse($result['passed']);
        self::assertSame('database.container-resolution', $result['findings'][0]['rule']);
    }

    public function test_plugin_cannot_resolve_core_access_registry(): void
    {
        file_put_contents(
            $this->pluginPath . '/Unsafe.php',
            "<?php\napp(\\App\\Services\\Plugins\\PluginCoreOperationRegistry::class);\n"
        );

        $result = app(PluginSecurityAuditor::class)->audit($this->pluginPath);

        self::assertFalse($result['passed']);
        self::assertSame('core.access.capability-resolution', $result['findings'][0]['rule']);
    }

    public function test_unparseable_php_fails_audit(): void
    {
        file_put_contents($this->pluginPath . '/Broken.php', "<?php class {");

        $result = app(PluginSecurityAuditor::class)->audit($this->pluginPath);

        self::assertFalse($result['passed']);
        self::assertSame('php.parse-error', $result['findings'][0]['rule']);
    }
}
