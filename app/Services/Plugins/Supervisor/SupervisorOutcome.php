<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Services\Plugins\Supervisor;

enum SupervisorOutcome: string
{
    case SUCCESS = 'success';
    case REJECTED = 'rejected';
    case UNAVAILABLE = 'unavailable';
    case PROTOCOL_ERROR = 'protocol_error';
}
