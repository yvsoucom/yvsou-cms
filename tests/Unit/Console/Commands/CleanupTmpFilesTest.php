<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Console\Commands;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class CleanupTmpFilesTest extends TestCase
{
    public function test_it_deletes_files_older_than_thirty_days_and_keeps_recent_files(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('tmp/session/expired.txt', 'old');
        Storage::disk('local')->put('tmp/session/recent.txt', 'new');

        $expiredPath = Storage::disk('local')->path('tmp/session/expired.txt');
        touch($expiredPath, Carbon::now()->subDays(31)->timestamp);

        $this->artisan('tmp:cleanup')->assertExitCode(0);

        Storage::disk('local')->assertMissing('tmp/session/expired.txt');
        Storage::disk('local')->assertExists('tmp/session/recent.txt');
    }

    public function test_it_completes_when_the_temporary_directory_is_absent(): void
    {
        Storage::fake('local');

        $this->artisan('tmp:cleanup')
            ->expectsOutput('Tmp cleanup complete.')
            ->assertExitCode(0);
    }
}
