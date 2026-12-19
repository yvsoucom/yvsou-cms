<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Services;

use App\Models\DomainManager;
use App\Models\User;

/**
 * Shared domain administration authority.
 *
 * Domain metadata and membership/grant administration remain owner/admin
 * operations; directory write rights do not imply administrative authority.
 */
final class DomainAdministrationService
{
    public function canManage(?User $actor, DomainManager $domain): bool
    {
        return $actor instanceof User && (
            (ConstantService::$adminHasAllRights && $actor->isAdmin())
            || (int) $domain->userid === (int) $actor->id
        );
    }
}
