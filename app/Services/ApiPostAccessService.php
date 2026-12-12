<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\DomainPost;
use App\Models\DomainPostId;

class ApiPostAccessService
{
    public function canRead(DomainPost $post): bool
    {
        $user = auth()->user();
        if ($user && ($user->isAdmin() || $user->isAuthorOfPost((string) $post->id))) {
            return true;
        }

        if ((int) $post->post_status !== 0) {
            return false;
        }

        $groupIds = DomainPostId::query()
            ->where('postid', $post->id)
            ->where('isTrash', false)
            ->pluck('groupid');

        $rights = app(RightsService::class);

        foreach ($groupIds as $groupId) {
            if ($rights->checkFileAccess((string) $groupId, (string) $post->id)) {
                return true;
            }
        }

        return false;
    }

    public function canComment(DomainPost $post): bool
    {
        if ((int) $post->post_status !== 0 || !$this->canRead($post)) {
            return false;
        }

        $groupIds = DomainPostId::query()
            ->where('postid', $post->id)
            ->where('isTrash', false)
            ->pluck('groupid');

        $rights = app(RightsService::class);

        foreach ($groupIds as $groupId) {
            if ($rights->checkCommentRightPermission((int) $post->id, (string) $groupId, 'WRITE')) {
                return true;
            }
        }

        return false;
    }
}
