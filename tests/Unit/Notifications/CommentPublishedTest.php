<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Tests\Unit\Notifications;

use App\Models\DomainComment;
use App\Models\User;
use App\Notifications\CommentPublished;
use Illuminate\Notifications\Messages\MailMessage;
use PHPUnit\Framework\TestCase;

final class CommentPublishedTest extends TestCase
{
    public function test_it_uses_the_mail_channel(): void
    {
        $notification = new CommentPublished(new User(), new DomainComment(), '/comments/1');

        self::assertSame(['mail'], $notification->via(new User()));
    }

    public function test_it_builds_a_mail_message_with_comment_content_and_action_url(): void
    {
        $comment = new DomainComment();
        $comment->comment_content = 'A newly published comment';
        $notifiable = new User();
        $notifiable->name = 'Comment recipient';
        $notification = new CommentPublished(new User(), $comment, 'https://example.test/comments/42');

        $mail = $notification->toMail($notifiable);

        self::assertInstanceOf(MailMessage::class, $mail);
        self::assertSame('Comment by: Comment recipient', $mail->subject);
        self::assertSame('Hello, Comment recipient!', $mail->greeting);
        self::assertContains('Your comment “A newly published comment” was submitted and is awaiting moderation.', $mail->introLines);
        self::assertSame('View Comment', $mail->actionText);
        self::assertSame('https://example.test/comments/42', $mail->actionUrl);
    }
}
