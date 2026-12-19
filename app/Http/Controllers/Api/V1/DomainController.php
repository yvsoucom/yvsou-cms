<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Support\Api\ApiResponse;
use App\Http\Requests\Api\V1\StoreDomainRequest;
use App\Http\Requests\Api\V1\UpdateDomainRequest;
use App\Http\Controllers\Controller;
use App\Models\DomainManager;
use App\Models\DomainGrantGroup;
use App\Services\DomainAdministrationService;
use App\Services\DomainAccessService;
use App\Models\DomainName;
use App\Models\DomainGrantUser;
use App\Models\DomainDict;
use App\Models\DomainTree;
use App\Services\ConstantService;
use App\Services\LocaleService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Services\DomainService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

class DomainController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $lang = $this->resolveDisplayLanguage($request);

        try {
            $query = DomainManager::query()
                ->select(['domainid', 'userid', 'm_type', 'cDate', 'sem', 'bHide'])
                ->where('bTrash', false);

            if (!(ConstantService::$adminHasAllRights && auth()->user()?->isAdmin())) {
                $query->where(function ($visible) {
                    $visible->where('bHide', false);
                    if (auth()->check()) {
                        $userId = (int) auth()->id();
                        $visible->orWhere('userid', $userId)
                            ->orWhereIn('domainid', DomainName::query()
                                ->select('domainid')
                                ->where('userid', $userId)
                                ->where('checked', 0))
                            ->orWhereIn('domainid', DomainGrantUser::query()
                                ->select('domainid')
                                ->where('userid', $userId))
                            ->orWhereIn('domainid', DomainGrantGroup::query()
                                ->select('domainid')
                                ->whereIn('grant_domain', DomainName::query()
                                    ->select('domainid')
                                    ->where('userid', $userId)
                                    ->where('checked', 0)));
                    }
                });
            }

            // Filter explicit child paths before pagination to avoid exposing children
            // whose parent has been moved to trash.
            $domainService = new DomainService();
            $domainAccess = app(DomainAccessService::class);
            $actor = $request->user();
            $visibleDomains = $query->get()
                ->filter(fn (DomainManager $domain): bool =>
                    preg_match('/^(?:[0-9]+(?:\\.[0-9]+)*)$/D', (string) $domain->domainid) === 1
                    && $domainService->isActiveDomainPath((string) $domain->domainid)
                    && $domainAccess->canView($actor, $domain)
                )
                ->values();

            $dictionaryIds = $visibleDomains
                ->map(fn (DomainManager $domain): int => (int) basename(str_replace('.', '/', (string) $domain->domainid)))
                ->unique()->values();
            $dictionaries = DomainDict::query()->whereIn('id', $dictionaryIds)->get()->keyBy('id');
            $translations = DomainTree::query()->whereIn('id', $dictionaryIds)->where('lang', $lang)->get()->keyBy('id');
            $visibleDomains = $visibleDomains->map(function (DomainManager $domain) use ($dictionaries, $translations, $lang): DomainManager {
                $dictionaryId = (int) basename(str_replace('.', '/', (string) $domain->domainid));
                $this->appendDictionaryMetadata($domain, $dictionaryId, $lang, $dictionaries->get($dictionaryId), $translations->get($dictionaryId));
                $domain->makeHidden(['bHide']);
                return $domain;
            });

            $perPage = 20;
            $page = max(1, LengthAwarePaginator::resolveCurrentPage());
            $domainsPage = new LengthAwarePaginator(
                $visibleDomains->forPage($page, $perPage)->values(),
                $visibleDomains->count(),
                $perPage,
                $page,
                ['path' => LengthAwarePaginator::resolveCurrentPath(), 'query' => request()->query()]
            );

            return ApiResponse::success($domainsPage, 'Domains fetched');
        } catch (Throwable $e) {
            report($e);
            return ApiResponse::error('Failed to fetch domains', null, 500);
        }
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $lang = $this->resolveDisplayLanguage($request);

        try {
            $domain = DomainManager::query()
                ->select(['domainid', 'userid', 'm_type', 'cDate', 'sem', 'bHide', 'bTrash'])
                ->where('domainid', $id)
                ->first();

            if ($domain === null) {
                return ApiResponse::error('Domain not found', ['id' => $id], 404);
            }

            $access = app(DomainAccessService::class);
            if (!$access->canView(auth()->user(), $domain)
                || !$access->findActiveDomain($id)) {
                return ApiResponse::error('Domain not found', ['id' => $id], 404);
            }

            $dictionaryId = (int) basename(str_replace('.', '/', $id));
            $dictionary = DomainDict::query()->find($dictionaryId);
            $translation = DomainTree::query()->where('id', $dictionaryId)->where('lang', $lang)->first();
            $this->appendDictionaryMetadata($domain, $dictionaryId, $lang, $dictionary, $translation);
            $domain->makeHidden(['bHide', 'bTrash']);
            return ApiResponse::success($domain, 'Domain fetched');
        } catch (Throwable $e) {
            report($e);
            return ApiResponse::error('Failed to fetch domain', null, 500);
        }
    }

    public function store(StoreDomainRequest $request): JsonResponse
    {
        try {
            $payload = $request->validated();
            $user = auth()->user();
            $parentDomainId = (string) $payload['parent_domainid'];

            if (!$user || !$user->canDomainRights($parentDomainId, 'ADDSUB')) {
                return ApiResponse::error('Forbidden: child-domain permission is required', null, 403);
            }

            $managerAttributes = array_intersect_key($payload, array_flip([
                'owner_rights',
                'own_group_rights',
                'grant_group_rights',
                'grant_user_rights',
                'any_user_rights',
                'bHide',
            ]));

            $domainId = (new DomainService())->insertApiDomain(
                $parentDomainId,
                $payload['title'],
                (int) $payload['lang'],
                $payload['description'] ?? null,
                (int) $user->id,
                request()->ip() ?? '0.0.0.0',
                $managerAttributes
            );

            $domain = DomainManager::query()->where('domainid', $domainId)->firstOrFail();
            return ApiResponse::success($domain, 'Domain created', 201);
        } catch (ValidationException $e) {
            return ApiResponse::error('Validation failed', $e->errors(), 422);
        } catch (HttpExceptionInterface $e) {
            return ApiResponse::error($e->getMessage(), null, $e->getStatusCode());
        } catch (Throwable $e) {
            report($e);
            return ApiResponse::error('Failed to create domain', null, 500);
        }
    }

    public function update(UpdateDomainRequest $request, string $id): JsonResponse
    {
        try {
            $result = DB::transaction(function () use ($request, $id): array {
                // Domain settings must serialize with ancestor trash and
                // permanent subtree deletion. Recheck activity and authority
                // only after the complete path is locked root-to-leaf.
                try {
                    app(DomainService::class)->lockActiveDomainPathForMutation($id);
                } catch (NotFoundHttpException) {
                    return ['outcome' => 'not_found'];
                }

                $domain = DomainManager::query()
                    ->where('domainid', $id)
                    ->where('m_type', 'c')
                    ->where('bTrash', false)
                    ->first();

                if ($domain === null) {
                    return ['outcome' => 'not_found'];
                }

                if (!$this->canManage($domain)) {
                    return ['outcome' => 'forbidden'];
                }

                $domain->fill($request->validated());
                $domain->save();

                return ['outcome' => 'updated', 'domain' => $domain->fresh()];
            }, 3);

            return match ($result['outcome']) {
                'not_found' => ApiResponse::error('Domain not found', ['id' => $id], 404),
                'forbidden' => ApiResponse::error('Forbidden', null, 403),
                default => ApiResponse::success($result['domain'], 'Domain updated'),
            };
        } catch (Throwable $e) {
            report($e);
            return ApiResponse::error('Failed to update domain', null, 500);
        }
    }

    public function destroy(string $id): JsonResponse
    {
        if (!config('app.pro')) {
            return ApiResponse::error('Pro access is required for domain trash operations', null, 403);
        }

        try {
            $actor = auth()->user();
            if ($actor === null) {
                return ApiResponse::error('Unauthorized', null, 401);
            }

            $outcome = app(\App\Services\DomainLifecycleService::class)->trash($actor, $id);

            return match ($outcome) {
                'trashed' => ApiResponse::success(['id' => $id], 'Domain moved to trash'),
                'forbidden' => ApiResponse::error('Forbidden', null, 403),
                'already_trashed' => ApiResponse::error('Domain is already in the trash', ['id' => $id], 409),
                default => ApiResponse::error('Domain not found', ['id' => $id], 404),
            };
        } catch (Throwable $e) {
            report($e);
            return ApiResponse::error('Failed to delete domain', null, 500);
        }
    }

    public function trashIndex(): JsonResponse
    {
        if (!config('app.pro')) {
            return ApiResponse::error('Pro access is required for domain trash operations', null, 403);
        }

        try {
            $query = DomainManager::query()
                ->select(['domainid', 'userid', 'm_type', 'cDate', 'sem'])
                ->where('bTrash', true)
                ->where('m_type', 'c');

            $user = auth()->user();
            if ($user === null) {
                return ApiResponse::error('Unauthorized', null, 401);
            }

            // Admins may inspect the trash listing even when the configured
            // override does not allow them to mutate another owner's domain.
            if (!$user->isAdmin()) {
                $query->where('userid', (int) $user->id);
            }

            return ApiResponse::success(
                $query->orderBy('domainid')->get(),
                'Trashed domains fetched'
            );
        } catch (Throwable $e) {
            report($e);
            return ApiResponse::error('Failed to fetch trashed domains', null, 500);
        }
    }

    public function restore(string $id): JsonResponse
    {
        if (!config('app.pro')) {
            return ApiResponse::error('Pro access is required for domain trash operations', null, 403);
        }

        try {
            $actor = auth()->user();
            if ($actor === null) {
                return ApiResponse::error('Unauthorized', null, 401);
            }

            $outcome = app(\App\Services\DomainLifecycleService::class)->restore($actor, $id);

            return match ($outcome) {
                'restored' => ApiResponse::success(['id' => $id], 'Domain restored'),
                'forbidden' => ApiResponse::error('Forbidden', null, 403),
                'not_trashed' => ApiResponse::error('Domain is not in the trash', ['id' => $id], 409),
                default => ApiResponse::error('Trashed domain not found', ['id' => $id], 404),
            };
        } catch (Throwable $e) {
            report($e);
            return ApiResponse::error('Failed to restore domain', null, 500);
        }
    }

    public function permanentlyDestroy(string $id): JsonResponse
    {
        if (!config('app.pro')) {
            return ApiResponse::error('Pro access is required for domain trash operations', null, 403);
        }

        try {
            $actor = auth()->user();
            if ($actor === null) {
                return ApiResponse::error('Unauthorized', null, 401);
            }

            $outcome = app(\App\Services\DomainLifecycleService::class)->permanentlyDelete($actor, $id);

            return match ($outcome) {
                'deleted' => ApiResponse::success(['id' => $id], 'Domain permanently deleted'),
                'forbidden' => ApiResponse::error('Forbidden', null, 403),
                'not_trashed' => ApiResponse::error('Domain must be in the trash before permanent deletion', ['id' => $id], 409),
                'active_descendant' => ApiResponse::error(
                    'All descendant domains must be moved to trash before permanent deletion',
                    ['id' => $id],
                    409
                ),
                'conflict' => ApiResponse::error(
                    'The domain or one of its descendants is no longer eligible for permanent deletion',
                    ['id' => $id],
                    409
                ),
                default => ApiResponse::error('Trashed domain not found', ['id' => $id], 404),
            };
        } catch (Throwable $e) {
            report($e);
            return ApiResponse::error('Failed to permanently delete domain', null, 500);
        }
    }

    private function resolveDisplayLanguage(Request $request): int
    {
        $languageIds = array_values(array_map(
            static fn (array $language): int => (int) $language['id'],
            ConstantService::LANGUAGE_CONFIG
        ));
        $validated = $request->validate([
            'lang' => ['sometimes', 'integer', Rule::in($languageIds)],
        ]);

        return (int) ($validated['lang'] ?? app(LocaleService::class)->getcurlang());
    }

    /**
     * Add localized display fields without changing the canonical numeric path.
     * A missing translation falls back to the original dictionary title.
     */
    private function appendDictionaryMetadata(
        DomainManager $domain,
        int $dictionaryId,
        int $lang,
        ?DomainDict $dictionary,
        ?DomainTree $translation
    ): DomainManager {
        $translatedTitle = trim((string) ($translation?->domain_dict_name ?? ''));
        $originalTitle = trim((string) ($dictionary?->title ?? ''));
        $hasTranslation = $translatedTitle !== '';

        $domain->setAttribute('dictionary_id', $dictionaryId);
        $domain->setAttribute('title', $hasTranslation ? $translatedTitle : $originalTitle);
        $domain->setAttribute('title_lang', $hasTranslation ? $lang : ($dictionary ? (int) $dictionary->lang : null));
        $domain->setAttribute('original_title', $originalTitle);
        $domain->setAttribute('original_lang', $dictionary ? (int) $dictionary->lang : null);
        $domain->setAttribute('description', $translation?->description ?? $dictionary?->description);

        return $domain;
    }

    private function canManage(DomainManager $domain): bool
    {
        return app(DomainAdministrationService::class)->canManage(auth()->user(), $domain);
    }
}
