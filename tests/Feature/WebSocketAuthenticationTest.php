<?php
// SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
// SPDX-FileContributor: Lican Huang
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Services\ApiTokenService;
use App\WebSocket\WsTokenAuthenticator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class WebSocketAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function valid_message_read_token_authenticates_its_owner(): void
    {
        $user = User::factory()->create();
        $plainToken = app(ApiTokenService::class)->issue($user, 'user', ['messages.read']);

        $identity = app(WsTokenAuthenticator::class)->authenticate($plainToken);

        self::assertSame($user->id, $identity['user_id'] ?? null);
        self::assertSame(['messages.read'], $identity['scopes'] ?? null);
    }

    #[Test]
    public function tokens_without_message_scopes_are_rejected(): void
    {
        $user = User::factory()->create();
        $plainToken = app(ApiTokenService::class)->issue($user, 'user', ['users.read']);

        self::assertNull(app(WsTokenAuthenticator::class)->authenticate($plainToken));
    }

    #[Test]
    public function invalid_tokens_are_rejected(): void
    {
        self::assertNull(app(WsTokenAuthenticator::class)->authenticate('not-a-valid-token'));
    }
}
