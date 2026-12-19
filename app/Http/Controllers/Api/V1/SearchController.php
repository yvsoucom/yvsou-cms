<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\DomainPost;
use App\Services\PostAccessService;
use App\Services\PostApiResourceService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SearchController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $payload = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:200'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $term = trim($payload['q']);
        /** @var \Illuminate\Pagination\Paginator $posts */
        $posts = DomainPost::query()
            ->select(['id', 'post_title', 'post_content', 'post_date'])
            ->where('post_status', 0)
            ->where(function ($query) use ($term): void {
                $query->where('post_title', 'like', '%' . $term . '%')
                    ->orWhere('post_content', 'like', '%' . $term . '%');
            })
            ->orderByDesc('post_date')
            ->simplePaginate((int) ($payload['per_page'] ?? 20));
        $items = $posts->getCollection();
        $visibleItems = app(PostAccessService::class)->filterReadablePosts(auth()->user(), $items);
        $items->splice(0, $items->count(), $visibleItems->all());
        app(PostApiResourceService::class)->attachDomainIds($visibleItems);

        return ApiResponse::success($posts, 'Search results fetched', 200, [
            'query' => $term,
        ]);
    }
}
