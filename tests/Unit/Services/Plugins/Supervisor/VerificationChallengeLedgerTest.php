<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Services\Plugins\Supervisor;

use App\Services\Plugins\Supervisor\VerificationChallengeLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class VerificationChallengeLedgerTest extends TestCase
{
    use RefreshDatabase;

    public function test_challenge_is_scoped_hashed_and_consumable_only_once(): void
    {
        $ledger = app(VerificationChallengeLedger::class);
        $digest = str_repeat('a', 64);
        $challenge = $ledger->issue('LedgerPlugin', 3, $digest, 8);

        self::assertSame(43, strlen($challenge));
        self::assertSame(1, DB::table('plugin_runtime_challenges')->count());
        $record = DB::table('plugin_runtime_challenges')->first();
        self::assertNotSame($challenge, $record->challenge_hash);
        self::assertSame(hash('sha256', $challenge), $record->challenge_hash);

        self::assertFalse($ledger->consume($challenge, 'OtherPlugin', 3, $digest, 8));
        self::assertFalse($ledger->consume($challenge, 'LedgerPlugin', 4, $digest, 8));
        self::assertFalse($ledger->consume($challenge, 'LedgerPlugin', 3, str_repeat('b', 64), 8));
        self::assertFalse($ledger->consume($challenge, 'LedgerPlugin', 3, $digest, 9));

        self::assertTrue($ledger->consume($challenge, 'LedgerPlugin', 3, $digest, 8));
        self::assertFalse($ledger->consume($challenge, 'LedgerPlugin', 3, $digest, 8));
        self::assertNotNull(DB::table('plugin_runtime_challenges')->first()->consumed_at);
    }

    public function test_expired_challenge_cannot_be_consumed(): void
    {
        $ledger = app(VerificationChallengeLedger::class);
        $digest = str_repeat('c', 64);
        $challenge = $ledger->issue('ExpiredPlugin', 1, $digest, 1, 1);

        DB::table('plugin_runtime_challenges')->update([
            'expires_at' => now()->subSecond(),
        ]);

        self::assertFalse($ledger->consume($challenge, 'ExpiredPlugin', 1, $digest, 1));
    }

    public function test_challenge_ttl_cannot_exceed_sixty_seconds(): void
    {
        $this->expectException(InvalidArgumentException::class);

        app(VerificationChallengeLedger::class)->issue(
            'LongChallengePlugin',
            1,
            str_repeat('d', 64),
            1,
            61,
        );
    }

    public function test_invalid_scope_is_rejected_before_challenge_creation(): void
    {
        $this->expectException(InvalidArgumentException::class);

        app(VerificationChallengeLedger::class)->issue(
            '../plugin',
            1,
            str_repeat('e', 64),
            1,
        );
    }

    public function test_noncanonical_challenge_cannot_be_consumed(): void
    {
        self::assertFalse(
            app(VerificationChallengeLedger::class)->consume(
                'not-a-challenge',
                'CanonicalPlugin',
                1,
                str_repeat('f', 64),
                1,
            )
        );
    }
}
