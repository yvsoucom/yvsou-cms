<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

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

    $domainUnreadIndex = DB::table('information_schema.statistics')
        ->where('table_schema', DB::getDatabaseName())
        ->where('table_name', 'domain_unread_subs')
        ->where('index_name', 'domain_unread_subs_domainid_unique')
        ->count();

    $unsignedBigIntegerColumns = DB::table('information_schema.columns')
        ->where('table_schema', DB::getDatabaseName())
        ->whereIn('table_name', [
            'domain_names', 'domain_managers', 'domain_id_manages',
            'domain_grant_users', 'logs', 'user_logs', 'invite_friends',
            'domain_unread_subs', 'domain_user_search_keys', 'domain_msg_reads',
            'domain_upload_attachs', 'domain_msg_centers', 'group_emails',
        ])
        ->whereIn('column_name', ['userid', 'from_userid', 'to_userid', 'userid_send'])
        ->where('column_type', 'bigint unsigned')
        ->count();

    $assert($domainManagerIndex === 1, 'Missing unique index on domain_managers.domainid.');
    $assert($domainNamesIndex === 2, 'Missing composite unique index on domain_names(domainid, userid).');
    $assert($domainUnreadIndex === 1, 'Missing unique index on domain_unread_subs.domainid.');
    $assert($unsignedBigIntegerColumns === 14, 'Expected all 14 user-ID columns to be BIGINT UNSIGNED.');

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
    $domainUnreadIndex = DB::selectOne(
        "SELECT 1 FROM pg_indexes WHERE tablename = 'domain_unread_subs' AND indexname = 'domain_unread_subs_domainid_unique'"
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
    $bigintUserIds = DB::table('information_schema.columns')
        ->where('table_schema', 'public')
        ->whereIn('table_name', [
            'domain_names', 'domain_managers', 'domain_id_manages',
            'domain_grant_users', 'logs', 'user_logs', 'invite_friends',
            'domain_unread_subs', 'domain_user_search_keys', 'domain_msg_reads',
            'domain_upload_attachs', 'domain_msg_centers', 'group_emails',
        ])
        ->whereIn('column_name', ['userid', 'from_userid', 'to_userid', 'userid_send'])
        ->where('data_type', 'bigint')
        ->count();

    $assert((int) $checks->aggregate === 14, 'Expected 14 PostgreSQL non-negative user-ID constraints.');
    $assert($bigintUserIds === 14, 'Expected all 14 user-ID columns to be BIGINT on PostgreSQL.');
}

if ($driver === 'mysql') {
    $assert($domainTreePrimary === ['id', 'lang'], 'domain_trees composite primary key changed.');
    $assert($messageReadPrimary === ['userid', 'lang', 'readtime'], 'domain_msg_reads composite primary key changed.');
} else {
    $assert($domainTreePrimary !== null && $domainTreePrimary->definition === 'PRIMARY KEY (id, lang)', 'domain_trees composite primary key changed.');
    $assert($messageReadPrimary !== null && $messageReadPrimary->definition === 'PRIMARY KEY (userid, lang, readtime)', 'domain_msg_reads composite primary key changed.');
    $assert($domainManagerIndex !== null, 'Missing unique index on domain_managers.domainid.');
    $assert($domainNamesIndex !== null, 'Missing composite unique index on domain_names(domainid, userid).');
    $assert($domainUnreadIndex !== null, 'Missing unique index on domain_unread_subs.domainid.');
}

$lengths = DB::table('information_schema.columns')
    ->where('table_schema', $driver === 'mysql' ? DB::getDatabaseName() : 'public')
    ->whereIn('table_name', ['domain_managers', 'domain_names', 'domain_unread_subs'])
    ->where('column_name', 'domainid')
    ->pluck('character_maximum_length', 'table_name');

$assert((int) ($lengths['domain_managers'] ?? 0) === 600, 'domain_managers.domainid must remain VARCHAR(600).');
$assert((int) ($lengths['domain_names'] ?? 0) === 600, 'domain_names.domainid must remain VARCHAR(600).');
$assert((int) ($lengths['domain_unread_subs'] ?? 0) === 600, 'domain_unread_subs.domainid must remain VARCHAR(600).');

fwrite(STDOUT, strtoupper($driver) . " migration compatibility checks passed.\n");
