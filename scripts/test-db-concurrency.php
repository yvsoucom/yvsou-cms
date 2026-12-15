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
use App\Models\DomainManager;
use App\Models\DomainName;
use App\Models\DomainGrantUser;
use App\Models\User;
use App\Services\ApiTokenService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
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
$ownerToken = $tokenService->issue($owner, 'user', ['domains.permissions', 'tokens.manage'], 'parallel-owner');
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
    echo "PASS: parallel membership join (".implode(',', array_column($membershipResponses, 'status')).")\n";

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

    echo "All real parallel database contention checks passed on {$connection}.\n";
} finally {
    $server->stop(3);
}
