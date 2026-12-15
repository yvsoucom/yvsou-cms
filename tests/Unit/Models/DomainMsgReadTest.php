<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\DomainMsgRead;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class DomainMsgReadTest extends TestCase
{
    use RefreshDatabase;

    public function test_message_read_marker_persists_all_columns_of_its_composite_identity(): void
    {
        $marker = DomainMsgRead::query()->create([
            'userid' => '42',
            'lang' => '30',
            'readtime' => '2026-05-06 07:08:09',
        ]);

        self::assertSame(42, $marker->userid);
        self::assertSame(30, $marker->lang);
        self::assertInstanceOf(Carbon::class, $marker->readtime);
        self::assertSame('userid', $marker->getKeyName());
        self::assertFalse($marker->getIncrementing());
        self::assertFalse($marker->usesTimestamps());

        $this->assertDatabaseHas('domain_msg_reads', [
            'userid' => 42,
            'lang' => 30,
            'readtime' => '2026-05-06 07:08:09',
        ]);
    }

    public function test_update_and_delete_use_the_original_full_composite_key(): void
    {
        $marker = DomainMsgRead::query()->create([
            'userid' => 42,
            'lang' => 30,
            'readtime' => '2026-05-06 07:08:09',
        ]);

        $marker->readtime = '2026-05-07 08:09:10';
        $marker->save();

        $this->assertDatabaseMissing('domain_msg_reads', [
            'userid' => 42,
            'lang' => 30,
            'readtime' => '2026-05-06 07:08:09',
        ]);
        $this->assertDatabaseHas('domain_msg_reads', [
            'userid' => 42,
            'lang' => 30,
            'readtime' => '2026-05-07 08:09:10',
        ]);

        $marker->delete();

        $this->assertDatabaseMissing('domain_msg_reads', [
            'userid' => 42,
            'lang' => 30,
            'readtime' => '2026-05-07 08:09:10',
        ]);
    }
}
