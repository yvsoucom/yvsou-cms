<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Notifications;

use App\Models\DomainComment;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class CommentReplied extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public User $user,
        public DomainComment $comment,
        public string $location
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $parentComment = $this->comment->comment_parent
            ? DomainComment::query()->find($this->comment->comment_parent)
            : null;

        $originalContent = $parentComment?->comment_content ?? $this->comment->comment_content;

        return (new MailMessage())
            ->subject("Your comment responded to by: {$this->user->name}")
            ->greeting("Hello, {$notifiable->name}")
            ->line("Your comment “{$originalContent}” was responded to by {$this->user->name}.")
            ->line("Reply: “{$this->comment->comment_content}”")
            ->action('View Reply', $this->location);
    }
}
