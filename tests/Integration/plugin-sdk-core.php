<?php
/**
 * SPDX-FileCopyrightText: 2027 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
declare(strict_types=1);

use App\Services\PluginRegistrationService;
use Illuminate\Contracts\Console\Kernel;
use Yvsou\PluginSdk\RegistrationClient;

require dirname(__DIR__, 2) . '/vendor/autoload.php';
require dirname(__DIR__, 2) . '/plugins/YVSOU-Plugin-SDK/packages/php/src/Protocol.php';
require dirname(__DIR__, 2) . '/plugins/YVSOU-Plugin-SDK/packages/php/src/RegistrationClient.php';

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
check(ini_set('openssl.cafile', $certificate) !== false, 'Could not configure the test CA certificate.');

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
    'requested_scopes' => ['identity.read'],
]);
$registrationId = (string) ($initial['registration_id'] ?? '');
check($registrationId !== '', 'Core did not return a registration ID.');
check(($initial['status'] ?? null) === 'pending', 'A new registration must remain pending.');
check(($client->poll()['status'] ?? null) === 'pending', 'The pending registration could not be polled.');

$registrations->approve($registrationId, ['identity.read']);
check(($client->poll()['status'] ?? null) === 'registered', 'Approval must not enable Core API access.');

$registrations->enable($registrationId);
check(($client->poll()['status'] ?? null) === 'enabled', 'The plugin did not observe its enabled status.');

$credential = $client->issueCredential();
$oldBearer = (string) ($credential['access_token'] ?? '');
check($oldBearer !== '', 'Core did not issue a bearer credential.');
$identity = $client->signedRequest('GET', '/api/v1/plugins/core/identity', '', $oldBearer);
check(($identity['registration_id'] ?? null) === $registrationId, 'The protected identity endpoint returned a different registration.');
check(($identity['scopes'] ?? null) === ['identity.read'], 'The protected identity endpoint returned unexpected scopes.');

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
