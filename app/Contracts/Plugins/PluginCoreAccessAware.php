<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
namespace App\Contracts\Plugins;

use App\Services\Plugins\PluginCoreAccess;

interface PluginCoreAccessAware
{
    public function setPluginCoreAccess(PluginCoreAccess $access): void;
}
