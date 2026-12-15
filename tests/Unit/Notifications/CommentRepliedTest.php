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
use App\Notifications\CommentReplied;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Messages\MailMessage;
use Tests\TestCase;

final class CommentRepliedTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_includes_the_original_comment_and_reply_in_the_email(): void
    {
        $author = User::factory()->create(['name' => 'Reply author']);
        $notifiable = User::factory()->create(['name' => 'Original commenter']);
        $parent = DomainComment::query()->create([
            'postid' => 100,
            'comment_ip' => '127.0.0.1',
            'comment_content' => 'Original question',
            'comment_parent' => 0,
            'userid' => $notifiable->id,
        ]);
        $reply = DomainComment::query()->create([
            'postid' => 100,
            'comment_ip' => '127.0.0.1',
            'comment_content' => 'Helpful answer',
            'comment_parent' => $parent->id,
            'userid' => $author->id,
        ]);

        $notification = new CommentReplied($author, $reply, 'https://example.test/post/100');
        $mail = $notification->toMail($notifiable);

        self::assertInstanceOf(MailMessage::class, $mail);
        self::assertSame('Your comment responded to by: Reply author', $mail->subject);
        self::assertSame('Hello, Original commenter', $mail->greeting);
        self::assertContains('Your comment “Original question” was responded to by Reply author.', $mail->introLines);
        self::assertContains('Reply: “Helpful answer”', $mail->introLines);
        self::assertSame('View Reply', $mail->actionText);
        self::assertSame('https://example.test/post/100', $mail->actionUrl);
    }

    public function test_root_comment_notification_does_not_fail_without_a_parent(): void
    {
        $author = new User();
        $author->name = 'Comment author';
        $notifiable = new User();
        $notifiable->name = 'Recipient';
        $comment = new DomainComment();
        $comment->comment_parent = 0;
        $comment->comment_content = 'Top-level comment';

        $mail = (new CommentReplied($author, $comment, '/post/100'))->toMail($notifiable);

        self::assertContains(
            'Your comment “Top-level comment” was responded to by Comment author.',
            $mail->introLines
        );
    }
}
