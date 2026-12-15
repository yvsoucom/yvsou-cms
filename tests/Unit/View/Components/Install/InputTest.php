<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\View\Components\Install;

use App\View\Components\Install\Input;
use Tests\TestCase;

final class InputTest extends TestCase
{
    public function test_it_renders_the_installer_input_component_view(): void
    {
        self::assertSame('components.install.input', (new Input())->render()->getName());
    }

    public function test_it_renders_input_attributes_and_escapes_the_old_value(): void
    {
        $html = view('components.install.input', [
            'label' => 'Installer email',
            'name' => 'admin_email',
            'type' => 'email',
            'value' => 'admin@example.test',
            'required' => true,
        ])->render();

        self::assertStringContainsString('for="admin_email"', $html);
        self::assertStringContainsString('type="email"', $html);
        self::assertStringContainsString('name="admin_email"', $html);
        self::assertStringContainsString('id="admin_email"', $html);
        self::assertStringContainsString('value="admin@example.test"', $html);
        self::assertStringContainsString('required', $html);
    }

    public function test_it_uses_old_input_before_the_configured_default(): void
    {
        $session = $this->app['session.store'];
        $session->put('_old_input', ['admin_name' => 'Restored Admin']);
        $this->app['request']->setLaravelSession($session);

        $html = view('components.install.input', [
                'label' => 'Administrator',
                'name' => 'admin_name',
                'value' => 'Default Admin',
            ])
            ->render();

        self::assertStringContainsString('value="Restored Admin"', $html);
        self::assertStringNotContainsString('value="Default Admin"', $html);
    }
}
