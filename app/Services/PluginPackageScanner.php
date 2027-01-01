<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);
namespace App\Services;

use Illuminate\Http\UploadedFile;
use RuntimeException;
use ZipArchive;

/** Inspects archive metadata and source without extracting or executing it. */
final class PluginPackageScanner
{
    private const MAX_BYTES = 52428800;
    private const MAX_EXPANDED = 104857600;
    private const MAX_ENTRIES = 2000;
    private const MAX_FILE = 20971520;

    public function scan(UploadedFile $upload): array
    {
        if (!$upload->isValid() || $upload->getSize() > self::MAX_BYTES) throw new RuntimeException('Invalid or oversized ZIP archive.');
        $zip = new ZipArchive();
        if ($zip->open($upload->getRealPath()) !== true) throw new RuntimeException('ZIP archive cannot be opened.');
        try {
            if ($zip->numFiles < 1 || $zip->numFiles > self::MAX_ENTRIES) throw new RuntimeException('Invalid ZIP entry count.');
            $root = null; $seen = []; $expanded = 0; $manifest = null; $findings = []; $files = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                if (!is_string($name) || $name === '' || str_contains($name, "\0")) throw new RuntimeException('Invalid ZIP path.');
                $name = str_replace('\\', '/', $name); $trim = rtrim($name, '/'); $parts = explode('/', $trim);
                if ($trim === '' || str_starts_with($name, '/') || preg_match('/\A[A-Za-z]:/', $name)
                    || in_array('.', $parts, true) || in_array('..', $parts, true)) throw new RuntimeException('Unsafe ZIP path.');
                $root ??= $parts[0];
                if ($parts[0] !== $root || isset($seen[$trim])) throw new RuntimeException('ZIP must contain one top-level directory and unique paths.');
                $seen[$trim] = true;
                $stat = $zip->statIndex($i); $size = (int) ($stat['size'] ?? -1);
                if ($size < 0 || $size > self::MAX_FILE) throw new RuntimeException('Oversized ZIP entry.');
                $expanded += $size; if ($expanded > self::MAX_EXPANDED) throw new RuntimeException('Expanded archive exceeds limit.');
                if (str_ends_with($name, '/')) continue;
                $files++;
                if ($trim === $root . '/plugin.json') {
                    $raw = $zip->getFromIndex($i, 65537);
                    if (!is_string($raw) || strlen($raw) > 65536) throw new RuntimeException('Manifest too large.');
                    $manifest = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
                }
                if (preg_match('/\.(php[0-9]?|phtml|phar)$/i', $trim)) {
                    $source = $zip->getFromIndex($i, min($size, 1048576));
                    if (is_string($source)) {
                        foreach (['eval\s*\(', 'base64_decode\s*\(', 'shell_exec\s*\(', 'passthru\s*\(', 'proc_open\s*\('] as $pattern) {
                            if (preg_match('/' . $pattern . '/i', $source)) { $findings[] = ['severity' => 'review', 'file' => $trim, 'rule' => 'Potentially dangerous PHP function: ' . $pattern]; }
                        }
                    }
                }
            }
            if (!is_array($manifest) || !is_string($manifest['id'] ?? null)
                || !preg_match('/\A[a-z][a-z0-9_-]{1,63}\z/D', $manifest['id'])
                || !is_string($manifest['version'] ?? null)) throw new RuntimeException('A valid root plugin.json manifest is required.');
            return ['plugin' => $manifest['id'], 'version' => $manifest['version'], 'files' => $files,
                'sha256' => hash_file('sha256', $upload->getRealPath()), 'findings' => $findings,
                'note' => 'Static heuristic scan only; no source was extracted or executed.'];
        } finally { $zip->close(); }
    }
}
