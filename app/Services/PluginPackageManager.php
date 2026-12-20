<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Services;

use Illuminate\Http\UploadedFile;
use RuntimeException;
use ZipArchive;

/**
 * Stores validated plugin releases outside the web root. This service never
 * executes plugin code and never extracts into Core's autoloaded plugins tree.
 */
final class PluginPackageManager
{
    private const MAX_ARCHIVE_BYTES = 52428800;
    private const MAX_EXPANDED_BYTES = 104857600;
    private const MAX_ENTRIES = 2000;
    private const MAX_ENTRY_BYTES = 20971520;

    public function __construct(private readonly ?string $packageRoot = null)
    {
    }

    /** @return array{id:string,version:string,name:string,path:string,sha256:string} */
    public function install(UploadedFile $upload): array
    {
        if (!$upload->isValid() || $upload->getSize() > self::MAX_ARCHIVE_BYTES) {
            throw new RuntimeException('Plugin archive is invalid or exceeds the upload limit.');
        }

        $archive = new ZipArchive();
        if ($archive->open($upload->getRealPath()) !== true) {
            throw new RuntimeException('Plugin archive cannot be opened.');
        }

        $stagingRoot = $this->root() . '/.staging';
        if (!is_dir($stagingRoot) && !mkdir($stagingRoot, 0700, true) && !is_dir($stagingRoot)) {
            $archive->close();
            throw new RuntimeException('Plugin staging directory cannot be created.');
        }

        $staging = $stagingRoot . '/' . bin2hex(random_bytes(16));
        if (!mkdir($staging, 0700)) {
            $archive->close();
            throw new RuntimeException('Plugin staging directory cannot be created.');
        }

        try {
            $entries = $this->validateArchive($archive);
            $root = $entries['root'];
            foreach ($entries['files'] as $entry) {
                $relative = substr($entry['name'], strlen($root) + 1);
                if ($relative === '') {
                    continue;
                }
                $target = $staging . '/' . $relative;
                $parent = dirname($target);
                if (!is_dir($parent) && !mkdir($parent, 0750, true) && !is_dir($parent)) {
                    throw new RuntimeException('Plugin directory could not be created.');
                }

                if ($entry['directory']) {
                    if (!is_dir($target) && !mkdir($target, 0750)) {
                        throw new RuntimeException('Plugin directory could not be created.');
                    }
                    continue;
                }

                $input = $archive->getStream($entry['name']);
                if (!is_resource($input)) {
                    throw new RuntimeException('Plugin archive entry cannot be read.');
                }
                $output = fopen($target, 'xb');
                if (!is_resource($output)) {
                    fclose($input);
                    throw new RuntimeException('Plugin archive entry cannot be written.');
                }

                try {
                    $copied = stream_copy_to_stream($input, $output, self::MAX_ENTRY_BYTES + 1);
                    if ($copied === false || $copied !== $entry['size'] || $copied > self::MAX_ENTRY_BYTES) {
                        throw new RuntimeException('Plugin archive entry size is invalid.');
                    }
                } finally {
                    fclose($input);
                    fclose($output);
                }
                chmod($target, 0440);
            }

            $manifestPath = $staging . '/plugin.json';
            if (!is_file($manifestPath) || is_link($manifestPath)) {
                throw new RuntimeException('Plugin package must contain plugin.json at its root.');
            }
            $manifest = json_decode((string) file_get_contents($manifestPath), true, 16, JSON_THROW_ON_ERROR);
            if (!is_array($manifest)) {
                throw new RuntimeException('Plugin manifest is invalid.');
            }

            $id = $manifest['id'] ?? strtolower($root);
            $version = $manifest['version'] ?? null;
            $name = $manifest['name'] ?? $id;
            if (!is_string($id) || !preg_match('/\A[a-z][a-z0-9_-]{1,63}\z/D', $id)
                || !is_string($version) || !preg_match('/\A[0-9A-Za-z][0-9A-Za-z.+_-]{0,63}\z/D', $version)
                || !is_string($name) || $name === '' || strlen($name) > 128) {
                throw new RuntimeException('Plugin manifest must define a valid id, version, and name.');
            }

            $destination = $this->root() . '/' . $id . '/' . $version;
            $parent = dirname($destination);
            if (!is_dir($parent) && !mkdir($parent, 0750, true) && !is_dir($parent)) {
                throw new RuntimeException('Plugin package directory cannot be created.');
            }
            if (file_exists($destination)) {
                throw new RuntimeException('This plugin version is already installed.');
            }

            $hash = hash_file('sha256', $upload->getRealPath());
            if (!is_string($hash) || !rename($staging, $destination)) {
                throw new RuntimeException('Plugin package could not be committed atomically.');
            }

            return ['id' => $id, 'version' => $version, 'name' => $name, 'path' => $destination, 'sha256' => $hash];
        } catch (\Throwable $exception) {
            $this->removeTree($staging);
            throw $exception;
        } finally {
            $archive->close();
        }
    }

    /** @return array{root:string,files:list<array{name:string,size:int,directory:bool}>} */
    private function validateArchive(ZipArchive $archive): array
    {
        if ($archive->numFiles < 1 || $archive->numFiles > self::MAX_ENTRIES) {
            throw new RuntimeException('Plugin archive entry count is invalid.');
        }

        $root = null;
        $seen = [];
        $files = [];
        $expanded = 0;

        for ($i = 0; $i < $archive->numFiles; $i++) {
            $name = $archive->getNameIndex($i);
            if (!is_string($name) || $name === '' || str_contains($name, "\0")) {
                throw new RuntimeException('Plugin archive contains an invalid path.');
            }
            $name = str_replace('\\', '/', $name);
            $directory = str_ends_with($name, '/');
            $trimmed = rtrim($name, '/');
            $parts = explode('/', $trimmed);
            if ($trimmed === '' || str_starts_with($name, '/') || preg_match('/\A[A-Za-z]:/', $name)
                || in_array('.', $parts, true) || in_array('..', $parts, true)) {
                throw new RuntimeException('Plugin archive contains an unsafe path.');
            }
            $currentRoot = $parts[0];
            if ($root === null) {
                $root = $currentRoot;
            }
            if ($currentRoot !== $root || count($parts) < 1 || isset($seen[$trimmed])) {
                throw new RuntimeException('Plugin archive must contain one top-level plugin directory with no duplicate paths.');
            }
            $seen[$trimmed] = true;

            $stat = $archive->statIndex($i);
            $size = (int) ($stat['size'] ?? -1);
            if ($size < 0 || $size > self::MAX_ENTRY_BYTES) {
                throw new RuntimeException('Plugin archive contains an oversized entry.');
            }
            $expanded += $size;
            if ($expanded > self::MAX_EXPANDED_BYTES) {
                throw new RuntimeException('Plugin archive expanded size exceeds the limit.');
            }

            $opsys = 0;
            $attributes = 0;
            if ($archive->getExternalAttributesIndex($i, $opsys, $attributes) && $opsys === ZipArchive::OPSYS_UNIX) {
                $type = ($attributes >> 16) & 0170000;
                if ($type !== 0 && $type !== 0100000 && $type !== 0040000) {
                    throw new RuntimeException('Plugin archive contains a special file.');
                }
                if ($directory && $type === 0100000) {
                    throw new RuntimeException('Plugin archive entry type is inconsistent.');
                }
            }
            $files[] = ['name' => $name, 'size' => $size, 'directory' => $directory];
        }

        if ($root === null) {
            throw new RuntimeException('Plugin archive is empty.');
        }
        return ['root' => $root, 'files' => $files];
    }

    private function root(): string
    {
        return rtrim($this->packageRoot ?? '/var/lib/yvsou/plugin-packages', '/');
    }

    private function removeTree(string $path): void
    {
        if (!is_dir($path) || is_link($path)) {
            return;
        }
        $items = scandir($path);
        if (!is_array($items)) {
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $child = $path . '/' . $item;
            if (is_dir($child) && !is_link($child)) {
                $this->removeTree($child);
            } else {
                @unlink($child);
            }
        }
        @rmdir($path);
    }
}
