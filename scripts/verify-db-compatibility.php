<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

use Illuminate\\Contracts\\Console\\Kernel;
use Illuminate\\Support\\Facades\\DB;

require dirname(__DIR__) . '/vendor/autoload.php';

$app = require_once dirname(__DIR__) . '/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$driver = DB::getDriverName();

if (!in_array($driver, ['mysql', 'pgsql'], true)) {
    throw new RuntimeException("Unsupported compatibility-test driver: {$driver}");
}

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

if ($driver === 'mysql') {
    $domainManagerIndex = DB::table('information_schema.statistics')
        ->where('table_schema', DB::getDatabaseName())
        ->where('table_name', 'domain_managers')
        ->where('index_name', 'domain_managers_domainid_unique')
        ->count();

    $domainNamesIndex = DB::table('information_schema.statistics')
        ->where('table_schema', DB::getDatabaseName())
        ->where('table_name', 'domain_names')
        ->where('index_name', 'domain_names_domainid_userid_unique')
        ->count();

    $assert($domainManagerIndex === 1, 'Missing unique index on domain_managers.domainid.');
    $assert($domainNamesIndex === 2, 'Missing composite unique index on domain_names(domainid, userid).');

    $domainTreePrimary = DB::table('information_schema.key_column_usage')
        ->where('table_schema', DB::getDatabaseName())
        ->where('table_name', 'domain_trees')
        ->where('constraint_name', 'PRIMARY')
        ->orderBy('ordinal_position')
        ->pluck('column_name')
        ->all();

    $messageReadPrimary = DB::table('information_schema.key_column_usage')
        ->where('table_schema', DB::getDatabaseName())
        ->where('table_name', 'domain_msg_reads')
        ->where('constraint_name', 'PRIMARY')
        ->orderBy('ordinal_position')
        ->pluck('column_name')
        ->all();
} else {
    $domainManagerIndex = DB::selectOne(
        "SELECT 1 FROM pg_indexes WHERE tablename = 'domain_managers' AND indexname = 'domain_managers_domainid_unique'"
    );
    $domainNamesIndex = DB::selectOne(
        "SELECT 1 FROM pg_indexes WHERE tablename = 'domain_names' AND indexname = 'domain_names_domainid_userid_unique'"
    );

    $domainTreePrimary = DB::selectOne(
        "SELECT pg_get_constraintdef(oid) AS definition FROM pg_constraint WHERE conrelid = 'domain_trees'::regclass AND contype = 'p'"
    );
    $messageReadPrimary = DB::selectOne(
        "SELECT pg_get_constraintdef(oid) AS definition FROM pg_constraint WHERE conrelid = 'domain_msg_reads'::regclass AND contype = 'p'"
    );

    $checks = DB::selectOne(
        "SELECT COUNT(*) AS aggregate FROM pg_constraint WHERE contype = 'c' AND conname LIKE '%_nonnegative_check'"
    );
    $assert((int) $checks->aggregate === 14, 'Expected 14 PostgreSQL non-negative user-ID constraints.');
}

if ($driver === 'mysql') {
    $assert($domainTreePrimary === ['id', 'lang'], 'domain_trees composite primary key changed.');
    $assert($messageReadPrimary === ['userid', 'lang', 'readtime'], 'domain_msg_reads composite primary key changed.');
} else {
    $assert($domainTreePrimary !== null && $domainTreePrimary->definition === 'PRIMARY KEY (id, lang)', 'domain_trees composite primary key changed.');
    $assert($messageReadPrimary !== null && $messageReadPrimary->definition === 'PRIMARY KEY (userid, lang, readtime)', 'domain_msg_reads composite primary key changed.');
    $assert($domainManagerIndex !== null, 'Missing unique index on domain_managers.domainid.');
    $assert($domainNamesIndex !== null, 'Missing composite unique index on domain_names(domainid, userid).');
}

$lengths = DB::table('information_schema.columns')
    ->where('table_schema', $driver === 'mysql' ? DB::getDatabaseName() : 'public')
    ->whereIn('table_name', ['domain_managers', 'domain_names'])
    ->where('column_name', 'domainid')
    ->pluck('character_maximum_length', 'table_name');

$assert((int) ($lengths['domain_managers'] ?? 0) === 600, 'domain_managers.domainid must remain VARCHAR(600).');
$assert((int) ($lengths['domain_names'] ?? 0) === 600, 'domain_names.domainid must remain VARCHAR(600).');

fwrite(STDOUT, strtoupper($driver) . " migration compatibility checks passed.\\n");
