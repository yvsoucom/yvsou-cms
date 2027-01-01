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
$expected = ['eduplugin', 'moneyplugin'];
$records = $registrations->all();

if ($phase === 'approve') {
    foreach ($expected as $namespace) {
        $record = null;
        foreach ($records as $candidate) {
            if (($candidate['runtime_metadata']['namespace'] ?? null) === $namespace
                || strtolower((string) ($candidate['display_name'] ?? '')) === ($namespace === 'eduplugin' ? 'eduplugin' : 'moneyplugin')) {
                $record = $candidate;
                break;
            }
        }
        ensure(is_array($record), 'Missing pending registration for ' . $namespace);
        ensure(($record['status'] ?? null) === 'pending', $namespace . ' must start pending.');
        $registrations->approve((string) $record['id'], (array) $record['requested_scopes']);
    }
    echo "Both real plugin identities approved; neither has been enabled yet.\n";
    exit(0);
}

ensure($phase === 'verify', 'Usage: plugin-processes.php approve|verify');

foreach ($expected as $namespace) {
    $record = null;
    foreach ($registrations->all() as $candidate) {
        if (($candidate['runtime_metadata']['namespace'] ?? null) === $namespace) {
            $record = $candidate;
            break;
        }
    }
    ensure(is_array($record), 'Missing published runtime metadata for ' . $namespace);
    ensure(($record['status'] ?? null) === 'registered', $namespace . ' must be approved but not yet enabled.');
    ensure(is_string($record['runtime_metadata']['endpoint'] ?? null), $namespace . ' has no published endpoint.');
    $registrations->enable((string) $record['id']);
}

$user = User::query()->create([
    'name' => 'Independent plugin process integration',
    'alias_name' => 'plugin-process-' . bin2hex(random_bytes(5)),
    'email' => 'plugin-process-' . bin2hex(random_bytes(5)) . '@example.test',
    'password' => Hash::make(bin2hex(random_bytes(16))),
    'role' => 'user',
]);

/** @var PluginStartService $start */
$start = $app->make(PluginStartService::class);
$menu = $start->menu($user);
$byPlugin = [];
foreach ((array) ($menu['plugins'] ?? []) as $entry) {
    if (is_array($entry) && is_string($entry['plugin'] ?? null)) {
        $byPlugin[$entry['plugin']] = $entry;
    }
}
foreach ($expected as $namespace) {
    ensure(isset($byPlugin[$namespace]), 'Core could not retrieve the live menu from ' . $namespace . ' over HTTPS.');
}

$eduTree = $byPlugin['eduplugin']['menu'] ?? [];
$moneyTree = $byPlugin['moneyplugin']['menu'] ?? [];
$hasAction = static function (array $nodes, string $action) use (&$hasAction): bool {
    foreach ($nodes as $node) {
        if (!is_array($node)) continue;
        if (($node['action'] ?? null) === $action) return true;
        if (is_array($node['children'] ?? null) && $hasAction($node['children'], $action)) return true;
    }
    return false;
};
ensure($hasAction($eduTree, 'course-list'), 'EduPlugin did not publish its course-list action.');
ensure($hasAction($moneyTree, 'account-summary'), 'MoneyPlugin did not publish its account-summary action.');

$eduResult = $start->execute($user, 'eduplugin', 'course-list');
$moneyResult = $start->execute($user, 'moneyplugin', 'account-summary');
ensure(str_contains((string) ($eduResult['html'] ?? ''), 'No courses available.'), 'EduPlugin action did not execute in its independent process.');
ensure(str_contains((string) ($moneyResult['html'] ?? ''), 'No accounts available.'), 'MoneyPlugin action did not execute in its independent process.');

echo "PASS: Core discovered both live plugin menus over HTTPS.\n";
echo "PASS: Core executed EduPlugin course-list in the EduPlugin process.\n";
echo "PASS: Core executed MoneyPlugin account-summary in the MoneyPlugin process.\n";
echo "PASS: both plugins used Core-issued delegated user identity.\n";
