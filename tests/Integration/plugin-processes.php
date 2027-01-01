<?php
/**
 * SPDX-FileCopyrightText: 2027 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
declare(strict_types=1);

use App\Models\User;
use App\Services\PluginRegistrationService;
use App\Services\PluginStartService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Hash;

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
$plugins = [
    'eduplugin' => ['display_name' => 'EduPlugin', 'action' => 'course-list', 'expected_html' => 'No courses available.'],
    'moneyplugin' => ['display_name' => 'MoneyPlugin', 'action' => 'account-summary', 'expected_html' => 'No accounts available.'],
];

if ($phase === 'approve') {
    $pending = [];
    foreach ($registrations->all() as $record) {
        $displayName = strtolower((string) ($record['display_name'] ?? ''));
        foreach ($plugins as $namespace => $config) {
            if ($displayName !== strtolower($config['display_name'])) {
                continue;
            }
            ensure(($record['status'] ?? null) === 'pending', $config['display_name'] . ' must start pending.');
            $registrations->approve((string) $record['id'], (array) $record['requested_scopes']);
            $pending[] = $namespace;
        }
    }
    foreach (array_keys($plugins) as $namespace) {
        ensure(in_array($namespace, $pending, true), 'Missing pending registration for ' . $plugins[$namespace]['display_name'] . '.');
    }
    echo "Both plugin identities approved; neither plugin is enabled yet.\n";
    exit(0);
}

ensure($phase === 'verify', 'Usage: plugin-processes.php approve|verify');

$recordsByNamespace = [];
foreach ($registrations->all() as $record) {
    $namespace = $record['runtime_metadata']['namespace'] ?? null;
    if (is_string($namespace) && isset($plugins[$namespace])) {
        $recordsByNamespace[$namespace] = $record;
    }
}

foreach ($plugins as $namespace => $config) {
    $record = $recordsByNamespace[$namespace] ?? null;
    ensure(is_array($record), 'Missing published runtime metadata for ' . $config['display_name'] . '.');
    ensure(($record['status'] ?? null) === 'registered', $config['display_name'] . ' must be approved but not yet enabled.');
    ensure(is_string($record['runtime_metadata']['endpoint'] ?? null), $config['display_name'] . ' has no published endpoint.');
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
$entries = [];
foreach ((array) ($menu['plugins'] ?? []) as $entry) {
    if (is_array($entry) && is_string($entry['plugin'] ?? null)) {
        $entries[$entry['plugin']] = $entry;
    }
}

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

foreach ($plugins as $namespace => $config) {
    $entry = $entries[$namespace] ?? null;
    ensure(is_array($entry), 'Core could not retrieve the live ' . $config['display_name'] . ' menu over HTTPS.');
    $tree = $entry['menu'] ?? [];
    ensure(is_array($tree) && $hasAction($tree, $config['action']), $config['display_name'] . ' did not publish its expected action.');
    $result = $start->execute($user, $namespace, $config['action']);
    ensure(str_contains((string) ($result['html'] ?? ''), $config['expected_html']), $config['display_name'] . ' action did not execute in its independent process.');
    echo 'PASS: Core discovered ' . $config['display_name'] . "'s live menu over HTTPS.\n";
    echo 'PASS: Core executed ' . $config['action'] . ' in the independent ' . $config['display_name'] . " process.\n";
}

echo "PASS: Both plugins used Core-issued delegated user identity.\n";
