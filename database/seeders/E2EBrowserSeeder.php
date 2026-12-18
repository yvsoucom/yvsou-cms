<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\DomainManager;
use App\Models\DomainName;
use App\Models\DomainPost;
use App\Models\DomainPostId;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Creates deterministic fixtures for the isolated Playwright browser database.
 *
 * Run only in the CI browser-test job after migrations:
 * php artisan db:seed --class=E2EBrowserSeeder
 */
final class E2EBrowserSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('testing')) {
            throw new \RuntimeException('E2E browser fixtures may only be seeded in the testing environment.');
        }

        $owner = User::query()->updateOrCreate(
            ['email' => 'e2e-owner@example.test'],
            [
                'name' => 'E2E Browser Owner',
                'alias_name' => 'E2E Owner',
                'password' => Hash::make('SecureE2EBrowserPass!2026'),
                'role' => 'user',
                'email_verified_at' => now(),
            ],
        );

        $member = User::query()->updateOrCreate(
            ['email' => 'e2e-member@example.test'],
            [
                'name' => 'E2E Browser Member',
                'alias_name' => 'E2E Member',
                'password' => Hash::make('SecureE2EBrowserPass!2026'),
                'role' => 'user',
                'email_verified_at' => now(),
            ],
        );

        User::query()->updateOrCreate(
            ['email' => 'e2e-admin@example.test'],
            [
                'name' => 'E2E Browser Administrator',
                'alias_name' => 'E2E Admin',
                'password' => Hash::make('SecureE2EBrowserPass!2026'),
                'role' => 'admin',
                'email_verified_at' => now(),
            ],
        );

        $writer = User::query()->updateOrCreate(
            ['email' => 'e2e-writer@example.test'],
            [
                'name' => 'E2E Directory Writer',
                'alias_name' => 'E2E Writer',
                'password' => Hash::make('SecureE2EBrowserPass!2026'),
                'role' => 'user',
                'email_verified_at' => now(),
            ],
        );

        $groupId = 'root.987654321';

        DomainName::query()->updateOrCreate(
            ['domainid' => $groupId, 'userid' => $writer->id],
            [
                'checked' => 0,
                'rights' => false,
                'name4group' => $member->alias_name,
            ],
        );

        $blockedMember = User::query()->updateOrCreate(
            ['email' => 'e2e-blocked@example.test'],
            [
                'name' => 'E2E Blocked Member',
                'alias_name' => 'E2E Blocked',
                'password' => Hash::make('SecureE2EBrowserPass!2026'),
                'role' => 'user',
                'email_verified_at' => now(),
            ],
        );

        DomainManager::query()->updateOrCreate(
            ['domainid' => $groupId, 'm_type' => 'c'],
            [
                'userid' => $owner->id,
                'any_user_rights' => 12,
                'own_group_rights' => 12,
                'cDate' => now(),
                'bHide' => false,
                'bTrash' => false,
            ],
        );

        DomainName::query()->updateOrCreate(
            ['domainid' => $groupId, 'userid' => $blockedMember->id],
            ['checked' => 1, 'name4group' => $blockedMember->alias_name],
        );

        $content = '<p>Seeded browser-test content.</p>';
        $post = DomainPost::query()->firstOrCreate(
            ['post_title' => 'E2E seeded post', 'post_author' => $owner->id],
            [
                'post_content' => $content,
                'post_date' => now(),
                'post_status' => 0,
                'ip' => '127.0.0.1',
                'md5code' => md5($content),
                'rights' => '44444',
                'comment_rights' => '66666',
            ],
        );

        DomainPostId::query()->firstOrCreate(
            ['postid' => $post->id, 'groupid' => $groupId],
            [
                'lang' => 30,
                'guserid' => $owner->id,
                'gDate' => now(),
                'isTrash' => false,
            ],
        );

        // Keep booking E2E fixtures separate from the domain mutated by group/post browser journeys.
        $bookingGroupId = 'root.987654323';
        DomainManager::query()->updateOrCreate(
            ['domainid' => $bookingGroupId, 'm_type' => 'c'],
            [
                'userid' => $owner->id,
                'any_user_rights' => 12,
                'cDate' => now(),
                'bHide' => false,
                'bTrash' => false,
            ],
        );

        $bookingContent = '<p>Seeded booking workflow content.</p>';
        $bookingPost = DomainPost::query()->updateOrCreate(
            ['post_title' => 'E2E booking seeded post', 'post_author' => $owner->id],
            [
                'post_content' => $bookingContent,
                'post_date' => now(),
                'post_status' => 0,
                'ip' => '127.0.0.1',
                'md5code' => md5($bookingContent),
                'rights' => '44444',
                'comment_rights' => '66666',
            ],
        );

        DomainPostId::query()->updateOrCreate(
            ['postid' => $bookingPost->id, 'groupid' => $bookingGroupId],
            [
                'lang' => 30,
                'guserid' => $owner->id,
                'gDate' => now(),
                'isTrash' => false,
            ],
        );

        // A second owner-managed destination domain supports copy/move journeys.
        DomainManager::query()->updateOrCreate(
            ['domainid' => 'root.987654322', 'm_type' => 'c'],
            [
                'userid' => $owner->id,
                'any_user_rights' => 12,
                'cDate' => now(),
                'bHide' => false,
                'bTrash' => false,
            ],
        );

        $movableContent = '<p>Seeded post for the browser move workflow.</p>';
        $movablePost = DomainPost::query()->firstOrCreate(
            ['post_title' => 'E2E movable post', 'post_author' => $owner->id],
            [
                'post_content' => $movableContent,
                'post_date' => now(),
                'post_status' => 0,
                'ip' => '127.0.0.1',
                'md5code' => md5($movableContent),
                'rights' => '44444',
                'comment_rights' => '66666',
            ],
        );

        DomainPostId::query()->firstOrCreate(
            ['postid' => $movablePost->id, 'groupid' => $groupId],
            [
                'lang' => 30,
                'guserid' => $owner->id,
                'gDate' => now(),
                'isTrash' => false,
            ],
        );

    }
}
