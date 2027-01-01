<?php
/**
 * SPDX-FileCopyrightText: 2027 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
declare(strict_types=1);

use App\Models\User;
use App\Models\Post;
use App\Services\PluginDelegationService;
use App\Services\PluginRegistrationService;
use App\Services\PluginServiceGatewayContract;
use App\Services\PluginShortcodeManager;
use App\Services\PluginDelegationSessionService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Gate;
use Illuminate\Contracts\Console\Kernel;
use Yvsou\PluginSdk\PluginApiKernel;
use Yvsou\PluginSdk\RegistrationClient;
use Yvsou\PluginSdk\Protocol;
use Yvsou\PluginSdk\DelegatedCoreApiClient;
use Yvsou\PluginSdk\DelegationSessionClient;

require dirname(__DIR__, 2) . '/vendor/autoload.php';
require dirname(__DIR__, 2) . '/plugins/YVSOU-Plugin-SDK/packages/php/src/Protocol.php';
require dirname(__DIR__, 2) . '/plugins/YVSOU-Plugin-SDK/packages/php/src/RegistrationClient.php';
require dirname(__DIR__, 2) . '/plugins/YVSOU-Plugin-SDK/packages/php/src/DelegationVerifier.php';
require dirname(__DIR__, 2) . '/plugins/YVSOU-Plugin-SDK/packages/php/src/PluginApiKernel.php';
require dirname(__DIR__, 2) . '/plugins/YVSOU-Plugin-SDK/packages/php/src/DelegationSessionClient.php';
require dirname(__DIR__, 2) . '/plugins/YVSOU-Plugin-SDK/packages/php/src/DelegatedCoreApiClient.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function expectCoreRejection(callable $request, string $expectedStatus): void
{
    try {
        $request();
    } catch (RuntimeException $error) {
        check(str_contains($error->getMessage(), $expectedStatus), 'Expected Core rejection ' . $expectedStatus . ', got: ' . $error->getMessage());
        return;
    }

    throw new RuntimeException('Expected Core to reject the plugin request with HTTP ' . $expectedStatus . '.');
}

$certificate = $argv[1] ?? '';
check($certificate !== '' && is_file($certificate), 'The local HTTPS certificate is missing.');
$app = require dirname(__DIR__, 2) . '/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

/** @var PluginRegistrationService $registrations */
$registrations = $app->make(PluginRegistrationService::class);

$client = new RegistrationClient(
    'https://localhost:8443',
    getenv('PLUGIN_IDENTITY_FILE') ?: dirname(__DIR__, 2) . '/storage/plugin-sdk-integration/identity.json',
    (string) getenv('PLUGIN_CORE_PUBLIC_KEY'),
);

$initial = $client->register([
    'display_name' => 'SDK/Core integration fixture',
    'description' => 'Ephemeral independent SDK process used by CI.',
    'version' => '1.0.0',
    'operator' => 'CI',
    'deployment_type' => 'remote',
    'requested_scopes' => ['identity.read', 'shortcodes.render', 'filters.apply', 'posts.read', 'users.read'],
]);
$registrationId = (string) ($initial['registration_id'] ?? '');
check($registrationId !== '', 'Core did not return a registration ID.');
check(($initial['status'] ?? null) === 'pending', 'A new registration must remain pending.');
check(($client->poll()['status'] ?? null) === 'pending', 'The pending registration could not be polled.');

$registrations->approve($registrationId, ['identity.read', 'shortcodes.render', 'filters.apply', 'posts.read', 'users.read']);
check(($client->poll()['status'] ?? null) === 'registered', 'Approval must not enable Core API access.');

$client->updateRuntimeMetadata([
    'namespace' => 'sdkfixture',
    'endpoint' => 'https://localhost:9444',
    'version' => '1.0.0',
]);

$registrations->enable($registrationId);
check(($client->poll()['status'] ?? null) === 'enabled', 'The plugin did not observe its enabled status.');

$credential = $client->issueCredential();
$oldBearer = (string) ($credential['access_token'] ?? '');
check($oldBearer !== '', 'Core did not issue a bearer credential.');
$identity = $client->signedRequest('GET', '/api/v1/plugins/core/identity', '', $oldBearer);
check(($identity['registration_id'] ?? null) === $registrationId, 'The protected identity endpoint returned a different registration.');
check(($identity['scopes'] ?? null) === ['identity.read', 'shortcodes.render', 'filters.apply', 'posts.read', 'users.read'], 'The protected identity endpoint returned unexpected scopes.');

$user = User::query()->create([
    'name' => 'SDK integration user',
    'alias_name' => 'sdk-integration-' . bin2hex(random_bytes(4)),
    'email' => 'sdk-integration-' . bin2hex(random_bytes(4)) . '@example.test',
    'password' => Hash::make(bin2hex(random_bytes(16))),
    'role' => 'user',
]);
$delegation = $app->make(PluginDelegationService::class)->issue($user, 'sdkfixture', ['shortcodes.render'], 'shortcode:integration-card');
$delegated = $client->introspectDelegation('sdkfixture', $delegation);
check(($delegated['subject_id'] ?? null) === $user->id, 'Signed plugin delegation did not resolve the user subject.');
check(($delegated['scopes'] ?? null) === ['shortcodes.render'], 'Signed plugin delegation returned unexpected scopes.');
check(($delegated['resource'] ?? null) === 'shortcode:integration-card', 'Signed plugin delegation returned an unexpected resource.');
expectCoreRejection(
    fn () => $client->introspectDelegation('sdkfixture', $delegation),
    'HTTP 401',
);

$sessionHandleSeen = false;
// Exercise Core-issued reusable session handles with two distinct users.
// Each handle can mint only fresh one-time tokens for the registered plugin's approved scopes.
$secondUser = User::query()->create([
    'name' => 'SDK integration second user',
    'alias_name' => 'sdk-integration-second-' . bin2hex(random_bytes(4)),
    'email' => 'sdk-integration-second-' . bin2hex(random_bytes(4)) . '@example.test',
    'password' => Hash::make(bin2hex(random_bytes(16))),
    'role' => 'user',
]);
Gate::define('viewAny', static fn ($actor, $modelClass): bool => $modelClass === Post::class);
Gate::define('view', static fn ($actor, $model): bool => $model instanceof User && (int) $actor->id === (int) $model->id);
$sessionService = $app->make(PluginDelegationSessionService::class);
$sessionA = $sessionService->create($user, 'sdkfixture');
$sessionB = $sessionService->create($secondUser, 'sdkfixture');
$issueForSession = static function (string $handle) use ($client): array {
    return $client->signedRequest(
        'POST',
        '/api/v1/plugins/sdkfixture/delegation-sessions/token',
        Protocol::canonicalJson([
            'session_handle' => $handle,
            'operation' => 'posts.read',
            'resource' => 'api:GET:/api/v1/posts',
        ]),
    );
};
$tokenAResponse = $issueForSession($sessionA);
$tokenBResponse = $issueForSession($sessionB);
$tokenA = (string) ($tokenAResponse['delegation_token'] ?? '');
$tokenB = (string) ($tokenBResponse['delegation_token'] ?? '');
check($tokenA !== '' && $tokenB !== '' && !hash_equals($tokenA, $tokenB), 'Core did not issue separate one-time tokens for two users.');
$delegationService = $app->make(PluginDelegationService::class);
$claimsA = $delegationService->consume($tokenA, 'sdkfixture');
$claimsB = $delegationService->consume($tokenB, 'sdkfixture');
check(($claimsA['subject_id'] ?? null) === $user->id, 'User A session produced the wrong delegated subject.');
check(($claimsB['subject_id'] ?? null) === $secondUser->id, 'User B session produced the wrong delegated subject.');
check($delegationService->consume($tokenA, 'sdkfixture') === null, 'A consumed user proxy token was replayable.');
expectCoreRejection(
    fn () => $client->signedRequest(
        'POST',
        '/api/v1/plugins/sdkfixture/delegation-sessions/token',
        Protocol::canonicalJson([
            'session_handle' => $sessionA,
            'operation' => 'posts.read',
            'resource' => 'api:DELETE:/api/v1/posts/1',
        ]),
    ),
    'HTTP 403',
);

// Exercise the shared Core business API through plugin mode. Both users call the
// same /users/{id} route, but Core policy checks keep their delegated contexts isolated.
$coreApi = new DelegatedCoreApiClient($client, 'sdkfixture');
$apiSessionA = $sessionService->create($user, 'sdkfixture');
$apiSessionB = $sessionService->create($secondUser, 'sdkfixture');
$userAResponse = $coreApi->request($apiSessionA, 'users.read', 'GET', '/api/v1/users/' . $user->id);
$userBResponse = $coreApi->request($apiSessionB, 'users.read', 'GET', '/api/v1/users/' . $secondUser->id);
check(is_array($userAResponse) && is_array($userBResponse), 'Plugin mode could not call the shared Core API for both users.');
expectCoreRejection(
    fn () => $coreApi->request($apiSessionA, 'users.read', 'GET', '/api/v1/users/' . $secondUser->id),
    'HTTP 403',
);

// A proxy token is consumed by the shared API middleware and cannot be replayed.
$replaySession = $sessionService->create($user, 'sdkfixture');
$proxy = (new DelegationSessionClient($client))->requestToken(
    'sdkfixture',
    $replaySession,
    'users.read',
    'api:GET:/api/v1/users/' . $user->id,
);
$proxyToken = (string) ($proxy['delegation_token'] ?? '');
$pluginCredential = (string) (($client->issueCredential()['access_token'] ?? ''));
check($proxyToken !== '' && $pluginCredential !== '', 'Core did not issue the required plugin and user credentials.');
$client->callDelegatedApi('GET', '/api/v1/users/' . $user->id, '', $pluginCredential, $proxyToken);
expectCoreRejection(
    fn () => $client->callDelegatedApi('GET', '/api/v1/users/' . $user->id, '', $pluginCredential, $proxyToken),
    'HTTP 401',
);

$kernel = new PluginApiKernel(
    'sdkfixture',
    static function (string $token, string $operation, string $resource) use ($client): array {
        $claims = (new DelegationVerifier($client, 'sdkfixture'))->verify($token, $operation, $resource);
        check(in_array($operation, $claims['scopes'] ?? [], true), 'Core delegation omitted the requested operation scope.');
        return $claims;
    },
    [
        'integration-card' => static function (array $attributes, string $content, array $claims) use (&$sessionHandleSeen): string {
            $sessionHandleSeen = is_string($claims['delegation_session_handle'] ?? null);
            return '<section data-subject="' . (int) $claims['subject_id'] . '">SDK shortcode OK</section>';
        },
    ],
    [
        'integration-count' => static fn (mixed $value, array $arguments, array $claims): int =>
            (int) $claims['subject_id'] + (int) ($arguments['offset'] ?? 0),
    ],
);
$gateway = new class($kernel) implements PluginServiceGatewayContract {
    public function __construct(private readonly PluginApiKernel $kernel) {}
    public function post(string $plugin, string $operation, array $payload, string $delegationToken, ?string $delegationSessionHandle = null): array
    {
        if ($plugin !== 'sdkfixture' || $operation !== 'shortcodes/render') {
            throw new RuntimeException('Unexpected plugin gateway operation.');
        }
        $response = $this->kernel->handle(
            'POST',
            '/api/v1/core/shortcodes/render',
            ['Authorization' => 'Bearer ' . $delegationToken, 'X-Plugin-Delegation-Session' => (string) $delegationSessionHandle],
            json_encode($payload, JSON_THROW_ON_ERROR),
        );
        if ($response['status'] !== 200) throw new RuntimeException('Isolated plugin kernel rejected the Core gateway request.');
        return $response['body'];
    }
};
Auth::setUser($user);
$rendered = (new PluginShortcodeManager($gateway, $app->make(PluginDelegationService::class), $app->make(PluginDelegationSessionService::class)))
    ->render('[sdkfixture/integration-card]');
Auth::forgetGuards();
check(str_contains($rendered, 'SDK shortcode OK'), 'Core shortcode manager did not delegate to the isolated SDK handler.');
check($sessionHandleSeen, 'Core did not pass a short-lived delegation session handle to the plugin handler.');

$filterToken = $app->make(PluginDelegationService::class)->issue($user, 'sdkfixture', ['filters.apply'], 'filter:integration-count');
$filterResponse = $kernel->handle(
    'POST',
    '/api/v1/core/filters/apply',
    ['Authorization' => 'Bearer ' . $filterToken],
    json_encode(['tag' => 'integration-count', 'value' => 0, 'arguments' => ['offset' => 2]], JSON_THROW_ON_ERROR),
);
check($filterResponse['status'] === 200, 'SDK plugin API kernel did not accept a valid filter delegation.');
check(($filterResponse['body']['value'] ?? null) === ((int) $user->id + 2), 'SDK plugin API kernel returned an incorrect filter result.');

$registrations->disable($registrationId);
check(($client->poll()['status'] ?? null) === 'disabled', 'The plugin did not observe the disabled status.');
expectCoreRejection(
    fn () => $client->signedRequest('GET', '/api/v1/plugins/core/identity', '', $oldBearer),
    'HTTP 403',
);

$registrations->enable($registrationId);
check(($client->poll()['status'] ?? null) === 'enabled', 'The plugin could not be re-enabled.');
expectCoreRejection(
    fn () => $client->signedRequest('GET', '/api/v1/plugins/core/identity', '', $oldBearer),
    'HTTP 401',
);

$freshCredential = $client->issueCredential();
$freshBearer = (string) ($freshCredential['access_token'] ?? '');
check($freshBearer !== '' && !hash_equals($oldBearer, $freshBearer), 'Re-enabling must require a fresh bearer credential.');
$freshIdentity = $client->signedRequest('GET', '/api/v1/plugins/core/identity', '', $freshBearer);
check(($freshIdentity['registration_id'] ?? null) === $registrationId, 'A fresh bearer could not access the protected endpoint.');

$registrations->revoke($registrationId);
check(($client->poll()['status'] ?? null) === 'revoked', 'The plugin did not observe revocation.');
expectCoreRejection(
    fn () => $client->signedRequest('GET', '/api/v1/plugins/core/identity', '', $freshBearer),
    'HTTP 403',
);

echo "SDK/Core HTTPS lifecycle integration passed.\n";
