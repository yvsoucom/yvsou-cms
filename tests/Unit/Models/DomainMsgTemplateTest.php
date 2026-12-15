<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\DomainMsgTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class DomainMsgTemplateTest extends TestCase
{
    use RefreshDatabase;

    public function test_message_template_uses_t_id_and_persists_optional_user_and_group_content(): void
    {
        $template = DomainMsgTemplate::query()->create([
            'user' => null,
            'groupid' => 'root.1',
            'msgText' => 'A reusable group announcement',
        ]);

        $fresh = DomainMsgTemplate::query()->findOrFail($template->t_id);

        self::assertSame('t_id', $fresh->getKeyName());
        self::assertSame('root.1', $fresh->groupid);
        self::assertSame('A reusable group announcement', $fresh->msgText);
        self::assertNull($fresh->user);
    }
}
