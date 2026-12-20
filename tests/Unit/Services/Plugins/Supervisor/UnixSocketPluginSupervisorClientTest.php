<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services\Plugins\Supervisor;

use App\Services\Plugins\Supervisor\SupervisorOutcome;
use App\Services\Plugins\Supervisor\SupervisorRequest;
use App\Services\Plugins\Supervisor\SupervisorResponseSignatureVerifier;
use App\Services\Plugins\Supervisor\UnixSocketPluginSupervisorClient;
use Tests\TestCase;

final class UnixSocketPluginSupervisorClientTest extends TestCase
{
    public function test_missing_or_untrusted_socket_configuration_fails_closed(): void
    {
        config([
            'plugin_supervisor.socket_path' => null,
            'plugin_supervisor.socket_owner_uid' => 0,
            'plugin_supervisor.socket_group_gid' => 0,
        ]);

        $client = new UnixSocketPluginSupervisorClient(app(SupervisorResponseSignatureVerifier::class));
        $request = SupervisorRequest::make(
            'inspect',
            'ExamplePlugin',
            1,
            str_repeat('a', 64),
        );

        $result = $client->send($request);

        self::assertSame(SupervisorOutcome::UNAVAILABLE, $result->outcome);
        self::assertFalse($result->succeeded());
        self::assertFalse($result->isRoutable());
    }

    public function test_transport_disabled_setting_blocks_direct_client_use(): void
    {
        config([
            'plugin_supervisor.transport_enabled' => false,
            'plugin_supervisor.socket_path' => '/run/yvsou-plugin-supervisor/control.sock',
            'plugin_supervisor.socket_owner_uid' => 0,
            'plugin_supervisor.socket_group_gid' => 0,
        ]);

        $client = new UnixSocketPluginSupervisorClient(app(SupervisorResponseSignatureVerifier::class));
        $request = SupervisorRequest::make(
            'inspect',
            'ExamplePlugin',
            1,
            str_repeat('a', 64),
        );

        self::assertSame(SupervisorOutcome::UNAVAILABLE, $client->send($request)->outcome);
    }

    public function test_application_tree_socket_path_is_rejected_before_connecting(): void
    {
        config([
            'plugin_supervisor.socket_path' => base_path('storage/fake-control.sock'),
            'plugin_supervisor.socket_owner_uid' => 0,
            'plugin_supervisor.socket_group_gid' => 0,
        ]);

        $client = new UnixSocketPluginSupervisorClient(app(SupervisorResponseSignatureVerifier::class));
        $request = SupervisorRequest::make(
            'health',
            'ExamplePlugin',
            1,
            str_repeat('a', 64),
        );

        self::assertSame(SupervisorOutcome::UNAVAILABLE, $client->send($request)->outcome);
    }
}
