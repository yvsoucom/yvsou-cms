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
use App\Notifications\PostCommented;
use Illuminate\Notifications\Messages\MailMessage;
use PHPUnit\Framework\TestCase;

final class PostCommentedTest extends TestCase
{
    public function test_it_formats_the_post_comment_notification_and_action_link(): void
    {
        $comment = new DomainComment();
        $comment->postid = 123;
        $comment->userid = 42;
        $comment->comment_content = 'A useful observation';

        $notifiable = new User();
        $notifiable->name = 'Post owner';

        $mail = (new PostCommented(new User(), $comment, '/post/123'))->toMail($notifiable);

        self::assertInstanceOf(MailMessage::class, $mail);
        self::assertSame('Your paper commented by: 42', $mail->subject);
        self::assertSame('Hello, Post owner', $mail->greeting);
        self::assertContains('Your paper “123” was commented on by 42.', $mail->introLines);
        self::assertContains('Comment: “A useful observation”', $mail->introLines);
        self::assertSame('View Comment', $mail->actionText);
        self::assertSame('/post/123', $mail->actionUrl);
    }
}
