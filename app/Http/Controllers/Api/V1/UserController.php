<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\LoginUserRequest;
use App\Http\Requests\Api\V1\StoreUserRequest;
use App\Http\Requests\Api\V1\UpdateUserRequest;
use App\Models\User;
use App\Models\DomainManager;
use App\Services\Auth\AuthService;
use App\Services\User\UserService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserController extends Controller
{
    public function __construct(
        private readonly UserService $userService,
        private readonly AuthService $authService
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        if (!$this->isAdministrator($request)) {
            return ApiResponse::error('Forbidden', null, 403);
        }

        $perPage = min(100, max(1, $request->integer('per_page', 20)));

        $users = User::query()->orderBy('id')->paginate($perPage)
            ->through(fn (User $user): array => $this->userPayload($user));

        return ApiResponse::success($users, 'Users fetched');
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $user = User::query()->find($id);
        if ($user === null) {
            return ApiResponse::error('User not found', ['id' => $id], 404);
        }

        if (!$this->isAdministrator($request) && (int) $request->user()->id !== $id) {
            return ApiResponse::error('Forbidden', null, 403);
        }

        return ApiResponse::success($this->userPayload($user), 'User fetched');
    }

    public function register(StoreUserRequest $request): JsonResponse
    {
        $user = $this->userService->create($request->safe()->only([
            'name', 'alias_name', 'email', 'password',
        ]));

        return ApiResponse::success($this->userPayload($user), 'User registered', 201);
    }

    public function login(LoginUserRequest $request): JsonResponse
    {
        try {
            [$user, $token] = $this->authService->login(
                $request->string('email')->toString(),
                $request->string('password')->toString()
            );
        } catch (\Throwable) {
            return ApiResponse::error('Invalid credentials', null, 401);
        }

        return ApiResponse::success([
            'token_type' => 'Bearer',
            'access_token' => $token,
            'user' => $this->userPayload($user),
        ], 'Login successful');
    }

    public function me(Request $request): JsonResponse
    {
        return ApiResponse::success($this->userPayload($request->user()), 'Current user fetched');
    }

    public function logout(Request $request): JsonResponse
    {
        $this->authService->logout((string) $request->bearerToken());
        return ApiResponse::success(null, 'Logout successful');
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        if (!$this->isAdministrator($request)) {
            return ApiResponse::error('Forbidden', null, 403);
        }

        $user = $this->userService->create($request->safe()->only([
            'name', 'alias_name', 'email', 'password',
        ]));

        return ApiResponse::success($this->userPayload($user), 'User created', 201);
    }

    public function update(UpdateUserRequest $request, int $id): JsonResponse
    {
        $actor = $request->user();
        $isAdmin = $this->isAdministrator($request);

        if (!$isAdmin && (int) $actor->id !== $id) {
            return ApiResponse::error('Forbidden', null, 403);
        }

        $user = $this->userService->find($id);
        if ($user === null) {
            return ApiResponse::error('User not found', ['id' => $id], 404);
        }

        $payload = $request->validated();
        if (!$isAdmin) {
            unset($payload['role'], $payload['email']);
        }

        if (
            $user->isAdmin()
            && isset($payload['role'])
            && $payload['role'] !== 'admin'
            && User::query()->where('role', 'admin')->count() <= 1
        ) {
            return ApiResponse::error('The last administrator cannot be demoted', null, 409);
        }

        return ApiResponse::success(
            $this->userPayload($this->userService->update($user, $payload)),
            'User updated'
        );
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        if (!$this->isAdministrator($request)) {
            return ApiResponse::error('Forbidden', null, 403);
        }

        if ((int) $request->user()->id === $id) {
            return ApiResponse::error('You cannot delete your own account through this endpoint', null, 409);
        }

        $user = $this->userService->find($id);
        if ($user === null) {
            return ApiResponse::error('User not found', ['id' => $id], 404);
        }

        if (DomainManager::query()->where('userid', $id)->exists()) {
            return ApiResponse::error(
                'Transfer or remove domain ownership before deleting this account',
                ['id' => $id],
                409
            );
        }

        $this->userService->delete($user);
        return ApiResponse::success(['id' => $id], 'User deleted');
    }

    /**
     * Keep API user representations allowlisted so newly added model attributes
     * cannot become externally visible by default.
     *
     * @return array<string, mixed>
     */
    private function userPayload(User $user): array
    {
        return $user->only([
            'id',
            'name',
            'alias_name',
            'email',
            'email_verified_at',
            'role',
            'created_at',
            'updated_at',
        ]);
    }

    private function isAdministrator(Request $request): bool
    {
        return $request->user() instanceof User && $request->user()->isAdmin();
    }
}
