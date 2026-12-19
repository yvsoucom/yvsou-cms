<?php
// SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

final class DeploymentModeTest extends TestCase
{
    public function test_web_mode_exposes_the_cms_interface_but_not_the_rest_api(): void
    {
        config(['cms.deployment_mode' => 'web']);

        $this->get('/about')->assertOk();
        $this->get('/api/v1/openapi.yaml')->assertNotFound();
        $this->get('/api/v1/auth/me')->assertNotFound();
        $this->get('/install/')->assertOk();
        $this->get('/up')->assertOk();
    }

    public function test_headless_mode_exposes_the_api_and_keeps_installer_and_health_available(): void
    {
        config(['cms.deployment_mode' => 'headless']);

        $this->get('/about')->assertNotFound();
        $this->get('/login')->assertNotFound();
        $this->get('/api/v1/openapi.yaml')->assertOk();
        $this->get('/api/v1/auth/me')->assertUnauthorized();
        $this->get('/install/')->assertOk();
        $this->get('/install/envForm')->assertOk();
        $this->get('/up')->assertOk();
    }

    public function test_both_mode_exposes_the_cms_interface_rest_api_installer_and_health(): void
    {
        config(['cms.deployment_mode' => 'both']);

        $this->get('/about')->assertOk();
        $this->get('/login')->assertOk();
        $this->get('/api/v1/openapi.yaml')->assertOk();
        $this->get('/api/v1/auth/me')->assertUnauthorized();
        $this->get('/install/')->assertOk();
        $this->get('/up')->assertOk();
    }
}
