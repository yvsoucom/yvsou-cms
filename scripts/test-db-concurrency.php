<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

/**
 * Real parallel API contention checks. Run only against a disposable MySQL or
 * PostgreSQL database after migrations have been applied:
 *
 *   php scripts/test-db-concurrency.php
 *
 * Each request is sent by a separate PHP process to a separate HTTP request;
 * the Laravel server opens independent database connections for each request.
 */

use App\Models\ApiToken;
use App\Models\Booking;
use App\Models\DomainManager;
use App\Models\DomainName;
use App\Models\DomainGrantUser;
use App\Models\DomainPost;
use App\Models\DomainPostId;
use App\Services\PostDomainAssociationService;
use App\Services\BookingService;
use App\Services\DomainLifecycleService;
use App\Services\DomainMembershipService;
use App\Models\User;
use App\Services\ApiTokenService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\UploadedFile;
use Symfony\Component\Process\Process;

if (($argv[1] ?? null) === 'worker') {
    $payload = json_decode((string) base64_decode($argv[2] ?? '', true), true, 512, JSON_THROW_ON_ERROR);
    $deadline = microtime(true) + 20;

    while (!is_file($payload['barrier'])) {
        if (microtime(true) > $deadline) {
            fwrite(STDERR, "Timed out waiting for concurrency barrier.\n");
            exit(2);
        }
        usleep(1000);
    }

    if (isset($payload['association_operation']) || isset($payload['domain_delete_operation']) || isset($payload['booking_upload_operation']) || isset($payload['domain_lifecycle_delete_operation']) || isset($payload['domain_parent_delete_operation']) || isset($payload['domain_parent_trash_hold_operation']) || isset($payload['domain_membership_join_after_lock_operation']) || isset($payload['domain_child_create_operation']) || isset($payload['domain_grant_create_operation']) || isset($payload['post_audit_operation'])) {
        require dirname(__DIR__).'/vendor/autoload.php';
        $app = require dirname(__DIR__).'/bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();

        try {
            if (isset($payload['domain_parent_trash_hold_operation'])) {
                DB::transaction(function () use ($payload): void {
                    $domain = DomainManager::query()
                        ->where('domainid', $payload['domain_id'])
                        ->where('m_type', 'c')
                        ->lockForUpdate()
                        ->firstOrFail();

                    touch($payload['locked_signal']);
                    $deadline = microtime(true) + 20;
                    while (!is_file($payload['join_started_signal'])) {
                        if (microtime(true) > $deadline) {
                            throw new RuntimeException('Timed out waiting for membership join to start.');
                        }
                        usleep(1000);
                    }

                    // Give the competing request time to reach the lock/read
                    // path while this transaction still owns the parent row.
                    usleep(250000);
                    $domain->bTrash = true;
                    $domain->save();
                }, 3);

                echo json_encode(['status' => 200], JSON_THROW_ON_ERROR);
                exit(0);
            }

            if (isset($payload['domain_membership_join_after_lock_operation'])) {
                $deadline = microtime(true) + 20;
                while (!is_file($payload['locked_signal'])) {
                    if (microtime(true) > $deadline) {
                        throw new RuntimeException('Timed out waiting for parent domain lock.');
                    }
                    usleep(1000);
                }

                touch($payload['join_started_signal']);
                $actor = User::query()->findOrFail((int) $payload['user_id']);
                $outcome = app(DomainMembershipService::class)->join(
                    $actor,
                    $payload['domain_id'],
                );
                $status = match ($outcome['outcome']) {
                    'created', 'existing' => 200,
                    'domain_not_found' => 404,
                    'blocked' => 409,
                    default => 409,
                };
                echo json_encode(['status' => $status, 'outcome' => $outcome['outcome']], JSON_THROW_ON_ERROR);
                exit(0);
            }

            if (isset($payload['domain_grant_create_operation'])) {
                $actor = User::query()->findOrFail((int) $payload['user_id']);
                $outcome = app(\App\Services\DomainGrantService::class)->create(
                    $actor,
                    $payload['source_domain_id'],
                    'group',
                    null,
                    $payload['target_domain_id'],
                );
                $status = match ($outcome['outcome']) {
                    'saved' => 200,
                    'domain_not_found', 'grant_target_not_found' => 404,
                    'forbidden' => 403,
                    default => 409,
                };
                echo json_encode(['status' => $status, 'outcome' => $outcome['outcome']], JSON_THROW_ON_ERROR);
                exit(0);
            }

            if (isset($payload['domain_child_create_operation'])) {
                $domainId = app(\App\Services\DomainService::class)->insertApiDomain(
                    $payload['parent_domain_id'],
                    $payload['title'],
                    30,
                    null,
                    (int) $payload['user_id'],
                    '127.0.0.1',
                );
                echo json_encode(['status' => 200, 'domain_id' => $domainId], JSON_THROW_ON_ERROR);
                exit(0);
            }

            if (isset($payload['domain_parent_delete_operation'])) {
                $actor = User::query()->findOrFail((int) $payload['user_id']);
                $lifecycle = app(DomainLifecycleService::class);
                $trashed = $lifecycle->trash($actor, $payload['domain_id']);
                $deleted = $trashed === 'trashed'
                    ? $lifecycle->permanentlyDelete($actor, $payload['domain_id'])
                    : $trashed;
                echo json_encode([
                    'status' => $deleted === 'deleted' ? 200 : 409,
                    'outcome' => $deleted,
                ], JSON_THROW_ON_ERROR);
                exit(0);
            }

            if (isset($payload['domain_lifecycle_delete_operation'])) {
                $actor = User::query()->findOrFail((int) $payload['user_id']);
                $lifecycle = app(DomainLifecycleService::class);
                $root = $lifecycle->trash($actor, $payload['domain_id']);
                $child = $lifecycle->trash($actor, $payload['child_domain_id']);
                if (!in_array($root, ['trashed', 'already_trashed'], true)
                    || !in_array($child, ['trashed', 'already_trashed'], true)) {
                    echo json_encode(['status' => 409], JSON_THROW_ON_ERROR);
                    exit(0);
                }
                $deleted = $lifecycle->permanentlyDelete($actor, $payload['domain_id']);
                echo json_encode(['status' => $deleted === 'deleted' ? 200 : 409], JSON_THROW_ON_ERROR);
                exit(0);
            }

            if (isset($payload['post_audit_operation'])) {
                $actor = User::query()->findOrFail((int) $payload['user_id']);
                app(\App\Services\PostModerationService::class)->setAuditStatus(
                    $actor,
                    (int) $payload['post_id'],
                    $payload['group_id'],
                    (bool) $payload['audited'],
                );
                echo json_encode(['status' => 200], JSON_THROW_ON_ERROR);
                exit(0);
            }

            if (isset($payload['booking_upload_operation'])) {
                $actor = User::query()->findOrFail((int) $payload['user_id']);
                $booking = Booking::query()->findOrFail((int) $payload['booking_id']);
                $file = new UploadedFile(
                    $payload['file_path'],
                    'concurrent-booking-upload.pdf',
                    'application/pdf',
                    null,
                    true
                );
                app(BookingService::class)->uploadForProvider($actor, $booking, $file);
                echo json_encode(['status' => 200], JSON_THROW_ON_ERROR);
                exit(0);
            }

            if (isset($payload['domain_delete_operation'])) {
                $deleted = app(\App\Services\DomainService::class)
                    ->permanentlyDeleteDomain($payload['domain_id']);
                echo json_encode(['status' => $deleted ? 200 : 409], JSON_THROW_ON_ERROR);
                exit(0);
            }

            $service = app(PostDomainAssociationService::class);
            $actor = User::query()->findOrFail((int) $payload['user_id']);
            if ($payload['association_operation'] === 'copy') {
                $service->copy(
                    (int) $payload['post_id'],
                    $payload['source_group'],
                    $payload['destination_group'],
                    $actor,
                    30,
                );
            } else {
                $service->move(
                    (int) $payload['post_id'],
                    $payload['source_group'],
                    $payload['destination_group'],
                    $actor,
                );
            }
            echo json_encode(['status' => 200], JSON_THROW_ON_ERROR);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $exception) {
            echo json_encode(['status' => 404], JSON_THROW_ON_ERROR);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $exception) {
            echo json_encode(['status' => $exception->getStatusCode()], JSON_THROW_ON_ERROR);
        }
        exit(0);
    }

    $handle = curl_init($payload['url']);
    curl_setopt_array($handle, [
        CURLOPT_CUSTOMREQUEST => $payload['method'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTPHEADER => [
            'Accept: application/json',
            'Content-Type: application/json',
            'Authorization: Bearer '.$payload['token'],
        ],
    ]);
    if (isset($payload['body'])) {
        curl_setopt($handle, CURLOPT_POSTFIELDS, json_encode($payload['body'], JSON_THROW_ON_ERROR));
    }

    $body = curl_exec($handle);
    $error = curl_error($handle);
    $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    curl_close($handle);

    if ($body === false) {
        fwrite(STDERR, "HTTP request failed: {$error}\n");
        exit(3);
    }

    echo json_encode(['status' => $status, 'body' => $body], JSON_THROW_ON_ERROR);
    exit(0);
}

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

function ensure(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function concurrentRequests(array $requests): array
{
    $barrier = tempnam(sys_get_temp_dir(), 'yvsou-race-');
    if ($barrier === false) {
        throw new RuntimeException('Unable to create concurrency barrier.');
    }
    unlink($barrier);

    $workers = [];
    try {
        foreach ($requests as $request) {
            $request['barrier'] = $barrier;
            $encoded = base64_encode(json_encode($request, JSON_THROW_ON_ERROR));
            $process = new Process([PHP_BINARY, __FILE__, 'worker', $encoded]);
            $process->start();
            $workers[] = $process;
        }

        // Release all independent worker processes from the same barrier.
        touch($barrier);

        $results = [];
        foreach ($workers as $process) {
            $process->wait();
            ensure($process->isSuccessful(), 'Concurrency worker failed: '.$process->getErrorOutput());
            $result = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
            $results[] = $result;
        }

        return $results;
    } finally {
        @unlink($barrier);
    }
}

function concurrentAssociationCalls(array $calls): array
{
    $barrier = tempnam(sys_get_temp_dir(), 'yvsou-association-race-');
    if ($barrier === false) {
        throw new RuntimeException('Unable to create association concurrency barrier.');
    }
    unlink($barrier);

    $workers = [];
    try {
        foreach ($calls as $call) {
            $call['barrier'] = $barrier;
            $encoded = base64_encode(json_encode($call, JSON_THROW_ON_ERROR));
            $process = new Process([PHP_BINARY, __FILE__, 'worker', $encoded]);
            $process->start();
            $workers[] = $process;
        }

        touch($barrier);
        $results = [];
        foreach ($workers as $process) {
            $process->wait();
            ensure($process->isSuccessful(), 'Association worker failed: '.$process->getErrorOutput());
            $results[] = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
        }

        return $results;
    } finally {
        @unlink($barrier);
    }
}

function createConcurrencyTestPost(User $owner, string $groupId, string $title): DomainPost
{
    $content = '<p>Parallel association test</p>';
    $post = DomainPost::query()->create([
        'post_title' => $title,
        'post_author' => $owner->id,
        'post_content' => $content,
        'post_date' => now(),
        'updated_at' => now()->subMinute(),
        'post_status' => 0,
        'ip' => '127.0.0.1',
        'md5code' => md5($content),
        'rights' => '44444',
        'comment_rights' => '66666',
    ]);

    DomainPostId::query()->create([
        'postid' => $post->id,
        'groupid' => $groupId,
        'lang' => 30,
        'guserid' => $owner->id,
        'gDate' => now(),
        'isTrash' => false,
    ]);

    return $post;
}

function associationCall(string $operation, DomainPost $post, string $source, string $destination, int $userId): array
{
    return [
        'association_operation' => $operation,
        'post_id' => $post->id,
        'source_group' => $source,
        'destination_group' => $destination,
        'user_id' => $userId,
    ];
}

function assertSuccessfulResponses(array $responses, string $label): void
{
    foreach ($responses as $response) {
        ensure(
            $response['status'] >= 200 && $response['status'] < 300,
            $label.' returned HTTP '.$response['status'].': '.$response['body']
        );
    }
}

$connection = DB::connection()->getDriverName();
ensure(in_array($connection, ['mysql', 'pgsql'], true), 'This harness requires MySQL or PostgreSQL; got '.$connection.'.');
ensure(extension_loaded('curl'), 'The PHP cURL extension is required.');
ensure(class_exists(Process::class), 'Symfony Process is required (composer dependency).');

$owner = User::factory()->create(['role' => 'admin']);
$member = User::factory()->create(['role' => 'user']);
$grantee = User::factory()->create(['role' => 'user']);

$domainId = 'parallel-membership-'.bin2hex(random_bytes(5)).'.example';
$grantDomainId = 'parallel-grants-'.bin2hex(random_bytes(5)).'.example';

foreach ([$domainId, $grantDomainId] as $id) {
    DomainManager::query()->create([
        'domainid' => $id,
        'userid' => $owner->id,
        'm_type' => 'c',
        'bHide' => false,
        'bTrash' => false,
        'IP' => '127.0.0.1',
        'cDate' => now(),
    ]);
}

$tokenService = app(ApiTokenService::class);
$memberToken = $tokenService->issue($member, 'user', ['domains.members'], 'parallel-member');
$ownerToken = $tokenService->issue($owner, 'user', ['domains.permissions', 'tokens.manage', 'posts.write'], 'parallel-owner');
$ownerTokenB = $tokenService->issue($owner, 'user', ['domains.permissions', 'tokens.manage', 'posts.write'], 'parallel-owner-b');
$revokedPlainToken = $tokenService->issue($owner, 'user', ['posts.read'], 'parallel-revoke-target');
$revokedTokenId = ApiToken::query()
    ->where('token_hash', hash('sha256', $revokedPlainToken))
    ->value('id');
ensure($revokedTokenId !== null, 'Unable to create secondary token for revocation contention.');

$port = (int) (getenv('CONCURRENCY_HTTP_PORT') ?: 18765);
$server = new Process([
    PHP_BINARY,
    'artisan',
    'serve',
    '--host=127.0.0.1',
    '--port='.$port,
    '--no-reload',
], dirname(__DIR__), ['PHP_CLI_SERVER_WORKERS' => '4']);
$server->start();

try {
    $baseUrl = 'http://127.0.0.1:'.$port;
    $ready = false;
    $deadline = microtime(true) + 30;
    while (microtime(true) < $deadline) {
        $socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
        if (is_resource($socket)) {
            fclose($socket);
            $ready = true;
            break;
        }
        if (!$server->isRunning()) {
            throw new RuntimeException('Laravel HTTP server exited early: '.$server->getErrorOutput());
        }
        usleep(100000);
    }
    ensure($ready, 'Laravel HTTP server did not become ready.');

    $membershipResponses = concurrentRequests([
        ['url' => $baseUrl.'/api/v1/domains/'.$domainId.'/membership', 'method' => 'POST', 'token' => $memberToken],
        ['url' => $baseUrl.'/api/v1/domains/'.$domainId.'/membership', 'method' => 'POST', 'token' => $memberToken],
    ]);
    assertSuccessfulResponses($membershipResponses, 'Concurrent membership joins');
    ensure(
        DomainName::query()->where('domainid', $domainId)->where('userid', $member->id)->count() === 1,
        'Concurrent membership joins created more than one membership row.'
    );
    echo "PASS: parallel membership join (".implode(',', array_column($membershipResponses, 'status')).")\\n";

    // Hold the parent row while a child membership join starts. The join must
    // wait for the root-to-leaf lock and then reject the now-trashed path.
    $membershipRaceRoot = (string) random_int(990000001, 995000000);
    $membershipRaceChildId = random_int(250000001, 300000000);
    $membershipRaceChild = $membershipRaceRoot.'.'.$membershipRaceChildId;
    foreach ([$membershipRaceRoot, $membershipRaceChild] as $id) {
        DomainManager::query()->create([
            'domainid' => $id,
            'userid' => $owner->id,
            'm_type' => 'c',
            'bHide' => false,
            'bTrash' => false,
            'IP' => '127.0.0.1',
            'cDate' => now(),
        ]);
    }
    DB::table('domain_tree_child_ids')->insert([
        'domainid' => $membershipRaceRoot,
        'child_id' => $membershipRaceChildId,
    ]);

    $lockedSignal = tempnam(sys_get_temp_dir(), 'yvsou-domain-locked-');
    $joinStartedSignal = tempnam(sys_get_temp_dir(), 'yvsou-join-started-');
    ensure(is_string($lockedSignal) && is_string($joinStartedSignal), 'Unable to create membership race signal files.');
    @unlink($lockedSignal);
    @unlink($joinStartedSignal);

    try {
        $membershipPathRace = concurrentAssociationCalls([
            [
                'domain_parent_trash_hold_operation' => true,
                'domain_id' => $membershipRaceRoot,
                'locked_signal' => $lockedSignal,
                'join_started_signal' => $joinStartedSignal,
            ],
            [
                'domain_membership_join_after_lock_operation' => true,
                'user_id' => $member->id,
                'domain_id' => $membershipRaceChild,
                'locked_signal' => $lockedSignal,
                'join_started_signal' => $joinStartedSignal,
            ],
        ]);
    } finally {
        @unlink($lockedSignal);
        @unlink($joinStartedSignal);
    }

    ensure(
        $membershipPathRace[0]['status'] === 200 && $membershipPathRace[1]['status'] === 404,
        'Child membership join was not serialized against parent trash: '.json_encode($membershipPathRace)
    );
    ensure(
        !DomainName::query()->where('domainid', $membershipRaceChild)->where('userid', $member->id)->exists(),
        'Membership was created beneath a parent that had already been trashed.'
    );
    $membershipRaceLifecycle = app(DomainLifecycleService::class);
    ensure($membershipRaceLifecycle->trash($owner, $membershipRaceChild) === 'trashed', 'Unable to trash the membership race child.');
    ensure($membershipRaceLifecycle->permanentlyDelete($owner, $membershipRaceRoot) === 'deleted', 'Unable to clean up the membership path race fixture.');
    echo "PASS: child membership join waits for parent trash (200,404)\\n";

    $grantBody = ['type' => 'user', 'user_id' => $grantee->id];
    $grantResponses = concurrentRequests([
        ['url' => $baseUrl.'/api/v1/domains/'.$grantDomainId.'/grants', 'method' => 'POST', 'token' => $ownerToken, 'body' => $grantBody],
        ['url' => $baseUrl.'/api/v1/domains/'.$grantDomainId.'/grants', 'method' => 'POST', 'token' => $ownerToken, 'body' => $grantBody],
    ]);
    assertSuccessfulResponses($grantResponses, 'Concurrent grant creation');
    ensure(
        DomainGrantUser::query()->where('domainid', $grantDomainId)->where('userid', $grantee->id)->count() === 1,
        'Concurrent grant creation created duplicate grant rows.'
    );
    echo "PASS: parallel grant creation (".implode(',', array_column($grantResponses, 'status')).")\n";

    $revokeUrl = $baseUrl.'/api/v1/tokens/'.$revokedTokenId;
    $revokeResponses = concurrentRequests([
        ['url' => $revokeUrl, 'method' => 'DELETE', 'token' => $ownerToken],
        ['url' => $revokeUrl, 'method' => 'DELETE', 'token' => $ownerToken],
    ]);
    assertSuccessfulResponses($revokeResponses, 'Concurrent token revocation');
    $revoked = ApiToken::query()->find($revokedTokenId);
    ensure($revoked !== null && (bool) $revoked->is_revoked, 'Concurrent revocation did not leave the token revoked.');
    ensure($tokenService->getScopes($revokedPlainToken) === [], 'A concurrently revoked token still exposes scopes.');
    echo "PASS: parallel token revocation (".implode(',', array_column($revokeResponses, 'status')).")\n";

    // Concurrent copies to the same destination must yield one insert and one conflict.
    $sourceGroup = 'parallel-post-source-'.bin2hex(random_bytes(5)).'.example';
    $copyGroup = 'parallel-post-copy-'.bin2hex(random_bytes(5)).'.example';
    $moveGroupA = 'parallel-post-move-a-'.bin2hex(random_bytes(5)).'.example';
    $moveGroupB = 'parallel-post-move-b-'.bin2hex(random_bytes(5)).'.example';
    foreach ([$sourceGroup, $copyGroup, $moveGroupA, $moveGroupB] as $id) {
        DomainManager::query()->create([
            'domainid' => $id,
            'userid' => $owner->id,
            'm_type' => 'c',
            'bHide' => false,
            'bTrash' => false,
            'IP' => '127.0.0.1',
            'cDate' => now(),
        ]);
    }

    // Two API editors submit the same version concurrently. The row lock
    // serializes them and the optimistic timestamp lets exactly one commit.
    $apiRacePost = createConcurrencyTestPost($owner, $sourceGroup, 'Concurrent API edit');
    $apiExpectedAt = $apiRacePost->updated_at?->toISOString();
    ensure(is_string($apiExpectedAt), 'Concurrent API edit fixture has no updated_at timestamp.');
    $apiEditRace = concurrentRequests([
        [
            'url' => $baseUrl.'/api/v1/posts/'.$apiRacePost->id,
            'method' => 'PATCH',
            'token' => $ownerToken,
            'body' => ['expected_updated_at' => $apiExpectedAt, 'post_title' => 'API editor A'],
        ],
        [
            'url' => $baseUrl.'/api/v1/posts/'.$apiRacePost->id,
            'method' => 'PATCH',
            'token' => $ownerTokenB,
            'body' => ['expected_updated_at' => $apiExpectedAt, 'post_title' => 'API editor B'],
        ],
    ]);
    $apiEditStatuses = array_column($apiEditRace, 'status');
    sort($apiEditStatuses);
    ensure($apiEditStatuses === [200, 409], 'Concurrent API edits must produce one success and one HTTP 409; got '.json_encode($apiEditStatuses));
    ensure(
        in_array($apiRacePost->fresh()->post_title, ['API editor A', 'API editor B'], true),
        'Concurrent API edits did not persist exactly one submitted title.'
    );
    echo "PASS: concurrent API post edits (".implode(',', $apiEditStatuses).")\n";

    // A delete and a stale edit must serialize on the same post row. Deletion
    // always wins the final lifecycle state, regardless of lock acquisition order.
    $deleteRacePost = createConcurrencyTestPost($owner, $sourceGroup, 'Concurrent API delete');
    $deleteExpectedAt = $deleteRacePost->updated_at?->toISOString();
    ensure(is_string($deleteExpectedAt), 'Concurrent API delete fixture has no updated_at timestamp.');
    $deleteEditRace = concurrentRequests([
        [
            'url' => $baseUrl.'/api/v1/posts/'.$deleteRacePost->id,
            'method' => 'PATCH',
            'token' => $ownerToken,
            'body' => ['expected_updated_at' => $deleteExpectedAt, 'post_title' => 'Edit racing with delete'],
        ],
        [
            'url' => $baseUrl.'/api/v1/posts/'.$deleteRacePost->id,
            'method' => 'DELETE',
            'token' => $ownerTokenB,
        ],
    ]);
    $deleteEditStatuses = array_column($deleteEditRace, 'status');
    sort($deleteEditStatuses);
    ensure(
        $deleteEditStatuses === [200, 200] || $deleteEditStatuses === [200, 409],
        'Concurrent API edit/delete returned unexpected statuses: '.json_encode($deleteEditStatuses)
    );
    ensure((int) $deleteRacePost->fresh()->post_status === 2, 'Concurrent API delete did not leave the post in trash.');
    echo "PASS: concurrent API post edit/delete (".implode(',', $deleteEditStatuses).")\n";

    // Audit-status transitions and API trash must serialize on the same
    // post row. Regardless of lock order, the final post must remain trashed.
    $auditDeletePost = createConcurrencyTestPost($owner, $sourceGroup, 'Concurrent audit and delete');
    $auditDeleteRace = concurrentRequests([
        [
            'url' => $baseUrl.'/api/v1/posts/'.$auditDeletePost->id,
            'method' => 'DELETE',
            'token' => $ownerToken,
        ],
        [
            'post_audit_operation' => true,
            'post_id' => $auditDeletePost->id,
            'group_id' => $sourceGroup,
            'user_id' => $owner->id,
            'audited' => true,
        ],
    ]);
    $auditDeleteStatuses = array_column($auditDeleteRace, 'status');
    sort($auditDeleteStatuses);
    ensure(
        $auditDeleteStatuses === [200, 200] || $auditDeleteStatuses === [200, 409],
        'Concurrent audit/delete returned unexpected statuses: '.json_encode($auditDeleteStatuses)
    );
    ensure(
        (int) $auditDeletePost->fresh()->post_status === 2,
        'Concurrent audit transition overwrote the final trashed post state.'
    );
    echo "PASS: concurrent post audit/delete (".implode(',', $auditDeleteStatuses).")\n";

    $copyPost = createConcurrencyTestPost($owner, $sourceGroup, 'Concurrent copy');
    $copyCalls = [
        associationCall('copy', $copyPost, $sourceGroup, $copyGroup, $owner->id),
        associationCall('copy', $copyPost, $sourceGroup, $copyGroup, $owner->id),
    ];
    $copyRace = concurrentAssociationCalls($copyCalls);
    $copyStatuses = array_column($copyRace, 'status');
    sort($copyStatuses);
    ensure($copyStatuses === [200, 409], 'Concurrent copies must produce one success and one HTTP 409; got '.json_encode($copyStatuses));
    ensure(
        DomainPostId::query()->where('postid', $copyPost->id)->where('groupid', $copyGroup)->count() === 1,
        'Concurrent copies created duplicate destination associations.'
    );
    echo "PASS: concurrent duplicate post copy (".implode(',', $copyStatuses).")\n";

    $movePost = createConcurrencyTestPost($owner, $sourceGroup, 'Concurrent move');
    $moveCalls = [
        associationCall('move', $movePost, $sourceGroup, $moveGroupA, $owner->id),
        associationCall('move', $movePost, $sourceGroup, $moveGroupA, $owner->id),
    ];
    $moveRace = concurrentAssociationCalls($moveCalls);
    $moveStatuses = array_column($moveRace, 'status');
    sort($moveStatuses);
    ensure($moveStatuses === [200, 404], 'Concurrent moves must produce one success and one HTTP 404; got '.json_encode($moveStatuses));
    ensure(DomainPostId::query()->where('postid', $movePost->id)->count() === 1, 'Concurrent moves changed the number of post associations.');
    ensure(DomainPostId::query()->where('postid', $movePost->id)->where('groupid', $moveGroupA)->exists(), 'Concurrent move did not leave the association at the destination.');
    echo "PASS: concurrent duplicate post move (".implode(',', $moveStatuses).")\n";

    $conflictingMovePost = createConcurrencyTestPost($owner, $sourceGroup, 'Conflicting concurrent moves');
    $conflictingMoveRace = concurrentAssociationCalls([
        associationCall('move', $conflictingMovePost, $sourceGroup, $moveGroupA, $owner->id),
        associationCall('move', $conflictingMovePost, $sourceGroup, $moveGroupB, $owner->id),
    ]);
    $conflictingMoveStatuses = array_column($conflictingMoveRace, 'status');
    sort($conflictingMoveStatuses);
    ensure($conflictingMoveStatuses === [200, 404], 'Conflicting concurrent moves must select exactly one destination; got '.json_encode($conflictingMoveStatuses));
    $finalAssociations = DomainPostId::query()->where('postid', $conflictingMovePost->id)->get();
    ensure($finalAssociations->count() === 1, 'Conflicting concurrent moves left multiple associations.');
    ensure(in_array($finalAssociations->first()->groupid, [$moveGroupA, $moveGroupB], true), 'Conflicting concurrent move ended at an unexpected destination.');
    echo "PASS: conflicting concurrent post moves (".implode(',', $conflictingMoveStatuses).")\n";

    // API domain-settings updates must serialize with the same domain
    // lifecycle locks used by trash and permanent deletion.
    $settingsRaceDomain = (string) random_int(970000001, 990000000);
    DomainManager::query()->create([
        'domainid' => $settingsRaceDomain,
        'userid' => $owner->id,
        'm_type' => 'c',
        'bHide' => false,
        'bTrash' => false,
        'IP' => '127.0.0.1',
        'cDate' => now(),
    ]);
    $domainSettingsToken = $tokenService->issue(
        $owner,
        'user',
        ['domains.write'],
        'parallel-domain-settings'
    );
    $settingsDeleteRace = concurrentAssociationCalls([
        [
            'url' => $baseUrl.'/api/v1/domains/'.$settingsRaceDomain,
            'method' => 'PATCH',
            'token' => $domainSettingsToken,
            'body' => ['bHide' => true],
        ],
        [
            'domain_parent_delete_operation' => true,
            'user_id' => $owner->id,
            'domain_id' => $settingsRaceDomain,
        ],
    ]);
    ensure(
        in_array($settingsDeleteRace[0]['status'], [200, 404], true)
            && $settingsDeleteRace[1]['status'] === 200,
        'API domain-settings/deletion race produced an unexpected result: '.json_encode($settingsDeleteRace)
    );
    ensure(
        !DomainManager::query()->where('domainid', $settingsRaceDomain)->exists(),
        'Domain-settings/deletion race left the target domain behind.'
    );
    echo "PASS: concurrent API domain settings/permanent deletion\n";

    // Group grants reference both source and target domains. Opposite-direction
    // grants must use one deterministic lock order, and target deletion must
    // remove every grant that references the deleted domain.
    $grantRaceSource = (string) random_int(920000000, 940000000);
    $grantRaceTarget = (string) random_int(940000001, 960000000);
    foreach ([$grantRaceSource, $grantRaceTarget] as $id) {
        DomainManager::query()->create([
            'domainid' => $id,
            'userid' => $owner->id,
            'm_type' => 'c',
            'bHide' => false,
            'bTrash' => false,
            'IP' => '127.0.0.1',
            'cDate' => now(),
        ]);
    }

    $oppositeGrantRace = concurrentAssociationCalls([
        [
            'domain_grant_create_operation' => true,
            'user_id' => $owner->id,
            'source_domain_id' => $grantRaceSource,
            'target_domain_id' => $grantRaceTarget,
        ],
        [
            'domain_grant_create_operation' => true,
            'user_id' => $owner->id,
            'source_domain_id' => $grantRaceTarget,
            'target_domain_id' => $grantRaceSource,
        ],
    ]);
    $oppositeGrantStatuses = array_column($oppositeGrantRace, 'status');
    sort($oppositeGrantStatuses);
    ensure($oppositeGrantStatuses === [200, 200], 'Opposite-direction group grants did not both complete: '.json_encode($oppositeGrantRace));

    $grantDeleteRace = concurrentAssociationCalls([
        [
            'domain_grant_create_operation' => true,
            'user_id' => $owner->id,
            'source_domain_id' => $grantRaceSource,
            'target_domain_id' => $grantRaceTarget,
        ],
        [
            'domain_parent_delete_operation' => true,
            'user_id' => $owner->id,
            'domain_id' => $grantRaceTarget,
        ],
    ]);
    ensure(
        in_array($grantDeleteRace[0]['status'], [200, 404], true) && $grantDeleteRace[1]['status'] === 200,
        'Group grant/target deletion race produced an unexpected result: '.json_encode($grantDeleteRace)
    );
    ensure(
        !DomainManager::query()->where('domainid', $grantRaceTarget)->exists(),
        'Target-domain deletion left the target domain behind.'
    );
    ensure(
        !DB::table('domain_grant_groups')->where(function ($query) use ($grantRaceTarget): void {
            $query->where('domainid', $grantRaceTarget)->orWhere('grant_domain', $grantRaceTarget);
        })->exists(),
        'Target-domain deletion left a group grant referencing the deleted domain.'
    );
    $grantCleanup = app(DomainLifecycleService::class);
    ensure($grantCleanup->trash($owner, $grantRaceSource) === 'trashed', 'Unable to trash the group-grant race source domain.');
    ensure($grantCleanup->permanentlyDelete($owner, $grantRaceSource) === 'deleted', 'Unable to clean up the group-grant race source domain.');
    echo "PASS: opposite-direction group grants and target-domain deletion\n";

    // Child creation must serialize with parent trash and permanent deletion.
    // Exactly one of two outcomes is legal: creation commits first and deletion
    // refuses the active child, or deletion commits first and creation sees 404.
    $childRaceRoot = (string) random_int(890000000, 920000000);
    DomainManager::query()->create([
        'domainid' => $childRaceRoot,
        'userid' => $owner->id,
        'm_type' => 'c',
        'bHide' => false,
        'bTrash' => false,
        'IP' => '127.0.0.1',
        'cDate' => now(),
    ]);

    $childRace = concurrentAssociationCalls([
        [
            'domain_child_create_operation' => true,
            'user_id' => $owner->id,
            'parent_domain_id' => $childRaceRoot,
            'title' => 'Concurrent child '.random_int(100000, 999999),
        ],
        [
            'domain_parent_delete_operation' => true,
            'user_id' => $owner->id,
            'domain_id' => $childRaceRoot,
        ],
    ]);

    $childCreateResult = $childRace[0];
    $parentDeleteResult = $childRace[1];
    ensure(
        ($childCreateResult['status'] === 200 && $parentDeleteResult['status'] === 409)
            || ($childCreateResult['status'] === 404 && $parentDeleteResult['status'] === 200),
        'Concurrent child creation/parent deletion produced an illegal outcome: '.json_encode($childRace)
    );

    if ($childCreateResult['status'] === 200) {
        $createdChildId = $childCreateResult['domain_id'];
        ensure(
            DomainManager::query()->where('domainid', $createdChildId)->where('bTrash', false)->exists(),
            'Child creation reported success without an active child record.'
        );
        ensure(
            DomainManager::query()->where('domainid', $childRaceRoot)->where('bTrash', true)->exists(),
            'Parent deletion race did not leave the parent trashed.'
        );

        $lifecycle = app(DomainLifecycleService::class);
        ensure($lifecycle->trash($owner, $createdChildId) === 'trashed', 'Unable to clean up the child created by the concurrency test.');
        ensure($lifecycle->permanentlyDelete($owner, $childRaceRoot) === 'deleted', 'Unable to clean up the parent/child concurrency fixture.');
    } else {
        ensure(
            !DomainManager::query()->where('domainid', $childRaceRoot)->exists(),
            'Parent deletion reported success but left the parent domain behind.'
        );
    }
    echo "PASS: concurrent child creation/parent deletion (".$childCreateResult['status'].",".$parentDeleteResult['status'].")\n";

    // Permanent domain deletion races with an API post edit. Both paths
    // serialize on the domain-path -> post lock; deletion must leave no orphan.
    $deleteRoot = (string) random_int(800000000, 850000000);
    $deleteChildId = random_int(150000000, 200000000);
    $deleteChild = $deleteRoot.'.'.$deleteChildId;
    foreach ([$deleteRoot, $deleteChild] as $id) {
        DomainManager::query()->create([
            'domainid' => $id,
            'userid' => $owner->id,
            'm_type' => 'c',
            'bHide' => false,
            'bTrash' => true,
            'IP' => '127.0.0.1',
            'cDate' => now(),
        ]);
    }
    DB::table('domain_tree_child_ids')->insert([
        'domainid' => $deleteRoot,
        'child_id' => $deleteChildId,
    ]);
    $domainDeletePost = createConcurrencyTestPost($owner, $deleteChild, 'Domain deletion race');
    $domainDeleteRace = concurrentRequests([
        [
            'domain_delete_operation' => true,
            'domain_id' => $deleteRoot,
        ],
        [
            'url' => $baseUrl.'/api/v1/posts/'.$domainDeletePost->id,
            'method' => 'PATCH',
            'token' => $ownerTokenB,
            'body' => ['post_title' => 'Edit racing with permanent domain deletion'],
        ],
    ]);
    ensure($domainDeleteRace[0]['status'] === 200, 'Permanent domain deletion failed during post-edit contention: '.json_encode($domainDeleteRace));
    ensure($domainDeleteRace[1]['status'] === 200 || $domainDeleteRace[1]['status'] === 404, 'Concurrent API post edit returned an unexpected status: '.json_encode($domainDeleteRace));
    ensure(!DomainManager::query()->where('domainid', $deleteRoot)->exists(), 'Permanent domain deletion left its root domain behind.');
    ensure(!DomainManager::query()->where('domainid', $deleteChild)->exists(), 'Permanent domain deletion left its child domain behind.');
    ensure(!DomainPostId::query()->where('postid', $domainDeletePost->id)->exists(), 'Permanent domain deletion left a subtree association behind.');
    ensure(!DomainPost::query()->whereKey($domainDeletePost->id)->exists(), 'Permanent domain deletion left an orphaned post behind.');
    echo "PASS: concurrent permanent domain deletion/API post edit (".implode(',', array_column($domainDeleteRace, 'status')).")\n";

    // Race a provider upload against trashing and permanently deleting its
    // domain subtree. Upload and deletion share domain -> post -> association
    // -> booking lock order. The winner determines whether the upload commits
    // first or is rejected after deletion; neither outcome may orphan a file.
    $bookingRaceRoot = (string) random_int(850000000, 890000000);
    $bookingRaceChildId = random_int(200000000, 250000000);
    $bookingRaceChild = $bookingRaceRoot.'.'.$bookingRaceChildId;
    foreach ([$bookingRaceRoot, $bookingRaceChild] as $id) {
        DomainManager::query()->create([
            'domainid' => $id,
            'userid' => $owner->id,
            'm_type' => 'c',
            'bHide' => false,
            'bTrash' => false,
            'IP' => '127.0.0.1',
            'cDate' => now(),
        ]);
    }
    DB::table('domain_tree_child_ids')->insert([
        'domainid' => $bookingRaceRoot,
        'child_id' => $bookingRaceChildId,
    ]);
    $bookingRacePost = createConcurrencyTestPost($owner, $bookingRaceChild, 'Booking upload/domain deletion race');
    $bookingRace = Booking::query()->create([
        'post_id' => $bookingRacePost->id,
        'requester_id' => $member->id,
        'status' => 'pending',
    ]);
    $stagedSource = tempnam(sys_get_temp_dir(), 'yvsou-booking-upload-');
    ensure(is_string($stagedSource), 'Unable to create booking upload race source file.');
    file_put_contents($stagedSource, 'private concurrent booking file');

    try {
        $bookingRaceResults = concurrentAssociationCalls([
            [
                'booking_upload_operation' => true,
                'user_id' => $owner->id,
                'booking_id' => $bookingRace->id,
                'file_path' => $stagedSource,
            ],
            [
                'domain_lifecycle_delete_operation' => true,
                'user_id' => $owner->id,
                'domain_id' => $bookingRaceRoot,
                'child_domain_id' => $bookingRaceChild,
            ],
        ]);
    } finally {
        @unlink($stagedSource);
    }

    ensure($bookingRaceResults[1]['status'] === 200, 'Domain lifecycle deletion failed during booking upload contention: '.json_encode($bookingRaceResults));
    ensure(
        in_array($bookingRaceResults[0]['status'], [200, 404], true),
        'Concurrent booking upload returned an unexpected status: '.json_encode($bookingRaceResults)
    );
    ensure(!DomainManager::query()->where('domainid', $bookingRaceRoot)->exists(), 'Booking race left its root domain behind.');
    ensure(!DomainManager::query()->where('domainid', $bookingRaceChild)->exists(), 'Booking race left its child domain behind.');
    ensure(!DomainPost::query()->whereKey($bookingRacePost->id)->exists(), 'Booking race left its orphaned post behind.');
    ensure(!Booking::query()->whereKey($bookingRace->id)->exists(), 'Booking race left its booking record behind.');
    ensure(
        Storage::disk('local')->allFiles('bookings/'.$bookingRace->id) === [],
        'Booking race left a private upload file after permanent domain deletion.'
    );
    Storage::disk('local')->deleteDirectory('bookings/'.$bookingRace->id);
    echo "PASS: concurrent booking upload/domain subtree deletion (".implode(',', array_column($bookingRaceResults, 'status')).")\n";

    echo "All real parallel database contention checks passed on {$connection}.\n";
} finally {
    $server->stop(3);
}
