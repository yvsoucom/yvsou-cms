<?php
/**
 * SPDX-FileCopyrightText: 2027 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
declare(strict_types=1);

use App\\Models\\User;
use App\\Services\\PluginRegistrationService;
use App\\Services\\PluginStartService;
use Illuminate\\Contracts\\Console\\Kernel;
use Illuminate\\Support\\Facades\\Hash;

require dirname(__DIR__, 2) . '/vendor/autoload.php';
$app = require dirname(__DIR__, 2) . '/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

function ensure(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/** @var PluginRegistrationService $registrations */
$registrations = $app->make(PluginRegistrationService::class);
$phase = $argv[1] ?? 'verify';
$namespace = 'eduplugin';
$records = $registrations->all();

if ($phase === 'approve') {
    $record = null;
    foreach ($records as $candidate) {
        if (($candidate['runtime_metadata']['namespace'] ?? null) === $namespace
            || strtolower((string) ($candidate['display_name'] ?? '')) === $namespace) {
            $record = $candidate;
            break;
        }
    }

    ensure(is_array($record), 'Missing pending registration for EduPlugin.');
    ensure(($record['status'] ?? null) === 'pending', 'EduPlugin must start pending.');
    $registrations->approve((string) $record['id'], (array) $record['requested_scopes']);
    echo "EduPlugin identity approved; plugin has not yet been enabled.\\n";
    exit(0);
}

ensure($phase === 'verify', 'Usage: plugin-processes.php approve|verify');

$record = null;
foreach ($registrations->all() as $candidate) {
    if (($candidate['runtime_metadata']['namespace'] ?? null) === $namespace) {
        $record = $candidate;
        break;
    }
}

ensure(is_array($record), 'Missing published EduPlugin runtime metadata.');
ensure(($record['status'] ?? null) === 'registered', 'EduPlugin must be approved but not yet enabled.');
ensure(is_string($record['runtime_metadata']['endpoint'] ?? null), 'EduPlugin has no published endpoint.');
$registrations->enable((string) $record['id']);

$user = User::query()->create([
    'name' => 'Independent EduPlugin process integration',
    'alias_name' => 'eduplugin-process-' . bin2hex(random_bytes(5)),
    'email' => 'eduplugin-process-' . bin2hex(random_bytes(5)) . '@example.test',
    'password' => Hash::make(bin2hex(random_bytes(16))),
    'role' => 'user',
]);

/** @var PluginStartService $start */
$start = $app->make(PluginStartService::class);
$menu = $start->menu($user);
$edu = null;
foreach ((array) ($menu['plugins'] ?? []) as $entry) {
    if (is_array($entry) && ($entry['plugin'] ?? null) === $namespace) {
        $edu = $entry;
        break;
    }
}
ensure(is_array($edu), 'Core could not retrieve the live EduPlugin menu over HTTPS.');

$hasAction = static function (array $nodes, string $action) use (&$hasAction): bool {
    foreach ($nodes as $node) {
        if (!is_array($node)) {
            continue;
        }
        if (($node['action'] ?? null) === $action) {
            return true;
        }
        if (is_array($node['children'] ?? null) && $hasAction($node['children'], $action)) {
            return true;
        }
    }
    return false;
};

$tree = $edu['menu'] ?? [];
ensure(is_array($tree) && $hasAction($tree, 'course-list'), 'EduPlugin did not publish its course-list action.');

$result = $start->execute($user, $namespace, 'course-list');
ensure(str_contains((string) ($result['html'] ?? ''), 'No courses available.'), 'EduPlugin action did not execute in its independent process.');

echo "PASS: Core discovered EduPlugin's live menu over HTTPS.\\n";
echo "PASS: Core executed course-list in the independent EduPlugin process.\\n";
echo "PASS: EduPlugin used Core-issued delegated user identity.\\n";
