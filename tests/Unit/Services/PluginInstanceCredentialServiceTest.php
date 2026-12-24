<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\PluginInstanceCredentialService;
use App\Services\PluginInstanceRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class PluginInstanceCredentialServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_registers_encrypted_secret_and_authenticates_only_exact_instance(): void
    {
        $service = app(PluginInstanceCredentialService::class);
        $secret = $service->register('eduplugin', 'edu-01', 'https://edu.example.test');
        self::assertFalse($service->authenticate('eduplugin', 'edu-01', $secret));
        app(PluginInstanceRegistry::class)->setEnabled('eduplugin', 'edu-01', true);

        self::assertSame(43, strlen($secret));
        self::assertTrue($service->authenticate('eduplugin', 'edu-01', $secret));
        self::assertFalse($service->authenticate('moneyplugin', 'edu-01', $secret));
        self::assertFalse($service->authenticate('eduplugin', 'edu-02', $secret));
        self::assertNotSame($secret, app(PluginInstanceRegistry::class)->find('eduplugin', 'edu-01')->credential_encrypted);
        self::assertSame($secret, $service->secretFor('eduplugin', 'edu-01'));
    }

    public function test_rotation_invalidates_old_secret_and_revocation_disables_new_secret(): void
    {
        $service = app(PluginInstanceCredentialService::class);
        $old = $service->register('eduplugin', 'edu-01', 'https://edu.example.test');
        app(PluginInstanceRegistry::class)->setEnabled('eduplugin', 'edu-01', true);
        $new = $service->rotate('eduplugin', 'edu-01');

        self::assertFalse($service->authenticate('eduplugin', 'edu-01', $old));
        self::assertFalse($service->authenticate('eduplugin', 'edu-01', $new));
        app(PluginInstanceRegistry::class)->setEnabled('eduplugin', 'edu-01', true);
        self::assertTrue($service->authenticate('eduplugin', 'edu-01', $new));
        $service->revoke('eduplugin', 'edu-01');
        self::assertFalse($service->authenticate('eduplugin', 'edu-01', $new));
    }

    public function test_http_endpoint_is_allowed_only_for_loopback(): void
    {
        $service = app(PluginInstanceCredentialService::class);
        $this->expectException(\InvalidArgumentException::class);
        $service->register('eduplugin', 'edu-01', 'http://example.test');
    }
}
