<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

$testsDirectory = dirname(__DIR__) . '/tests';

$forbiddenPatterns = [
    'test_declared_public_methods_are_callable' => 'generated reflection invocation test',
    "markTestSkipped('Auto generated')" => 'generated skipped test placeholder',
    'ServiceContractTestCase' => 'generic service contract smoke test',
    'Auto-filled placeholder' => 'dummy-value generated test body',
    'assertInstanceOf(Throwable::class, $exception)' => 'exception-as-success assertion',
];

$violations = [];

$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($testsDirectory, FilesystemIterator::SKIP_DOTS)
);

foreach ($iterator as $file) {
    if (!$file->isFile() || $file->getExtension() !== 'php') {
        continue;
    }

    $contents = file_get_contents($file->getPathname());
    if ($contents === false) {
        fwrite(STDERR, "Unable to read test file: {$file->getPathname()}\n");
        exit(2);
    }

    foreach ($forbiddenPatterns as $pattern => $description) {
        if (str_contains($contents, $pattern)) {
            $violations[] = sprintf('%s: %s', $file->getPathname(), $description);
        }
    }
}

if ($violations !== []) {
    fwrite(STDERR, "Non-behavioral generated test patterns were found:\n");
    foreach ($violations as $violation) {
        fwrite(STDERR, " - {$violation}\n");
    }
    exit(1);
}

fwrite(STDOUT, "Test quality guard passed: no generated reflection smoke tests or dummy-value placeholders found.\n");
