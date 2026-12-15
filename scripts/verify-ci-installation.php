<?php
// SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary

require dirname(__DIR__) . '/vendor/autoload.php';
$app = require dirname(__DIR__) . '/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$checks = [
    'application name' => config('app.name') === 'YVSOU CI Installer',
    'application locale' => config('app.locale') === 'en',
    'SQLite selected' => config('database.default') === 'sqlite',
    'SQLite file exists' => is_file((string) config('database.connections.sqlite.database')),
    'users table migrated' => \Illuminate\Support\Facades\Schema::hasTable('users'),
    'CI administrator exists' => \Illuminate\Support\Facades\DB::table('users')
        ->where('email', 'ci-admin@example.test')->where('role', 'admin')->exists(),
    'installation marker exists' => is_file(storage_path('installed.lock')),
];
$failed = [];
foreach ($checks as $label => $passed) {
    printf("%s %s\n", $passed ? 'PASS' : 'FAIL', $label);
    if (!$passed) $failed[] = $label;
}
if ($failed !== []) {
    fwrite(STDERR, 'Installation verification failed: ' . implode(', ', $failed) . PHP_EOL);
    exit(1);
}
echo "Complete web installer verification passed." . PHP_EOL;
