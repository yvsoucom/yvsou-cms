<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Services\Plugins;

use Illuminate\Filesystem\Filesystem;

/**
 * Fail-closed static checks for plugin access to Core-owned persistence.
 *
 * This is an audit gate, not a PHP sandbox: same-process plugin code can still
 * use reflection, dynamic calls, or other mechanisms that static checks cannot
 * reliably detect. Untrusted plugins require process/OS/database isolation.
 */
final class PluginSecurityAuditor
{
    public function __construct(private readonly Filesystem $files)
    {
    }

    /**
     * @return array<int, string> Human-readable findings; an empty list passes.
     */
    public function audit(string $pluginPath, string $pluginName): array
    {
        $findings = [];
        $prefix = strtolower($pluginName) . '_';
        $migrationRoot = $pluginPath . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'migrations';

        foreach ($this->files->allFiles($pluginPath) as $file) {
            if (strtolower($file->getExtension()) !== 'php') {
                continue;
            }

            $path = $file->getPathname();
            $source = $this->files->get($path);
            $isMigration = str_starts_with($path, $migrationRoot . DIRECTORY_SEPARATOR);
            if (preg_match_all('/\\b(?:DB|\\\\Illuminate\\\\Support\\\\Facades\\\\DB)::table\\s*\\(\\s*[\'\"]([^\'\"]+)[\'\"]/i', $source, $tableCalls)) {
                foreach ($tableCalls[1] as $table) {
                    if (!str_starts_with(strtolower($table), $prefix)) {
                        $findings[] = $this->relative($pluginPath, $path) . ': direct access to non-plugin table [' . $table . '] is prohibited; use CorePluginApi.';
                    }
                }
            }

            if (preg_match('/\\b(?:DB|\\\\Illuminate\\\\Support\\\\Facades\\\\DB)::(?!table\\s*\\(|(?:beginTransaction|commit|rollBack|transaction)\\s*\\()[A-Za-z_]/i', $source)
                || preg_match('/\\b(?:DB|\\\\Illuminate\\\\Support\\\\Facades\\\\DB)::table\\s*\\(\\s*(?![\'\"])/i', $source)) {
                $findings[] = $this->relative($pluginPath, $path) . ': dynamic or raw database access is prohibited; use plugin-owned repositories and CorePluginApi.';
            }

            if (preg_match('/\b(?:app|resolve)\s*\(\s*[\'"]db[\'"]/i', $source)
                || preg_match('/\bnew\s+\\\\?PDO\b/i', $source)) {
                $findings[] = $this->relative($pluginPath, $path) . ': direct database connection access is prohibited.';
            }
            if (preg_match_all('/(?:protected|public)\\s+\\$table\\s*=\\s*[\'\"]([^\'\"]+)[\'\"]/i', $source, $modelTables)) {
                foreach ($modelTables[1] as $table) {
                    if (!str_starts_with(strtolower($table), $prefix)) {
                        $findings[] = $this->relative($pluginPath, $path) . ': plugin model maps to non-plugin table [' . $table . '].';
                    }
                }
            }

            if (preg_match('/\\bAuth::user\\s*\\(\\s*\\)|\\bauth\\s*\\(\\s*\\)\\s*->\\s*user\\s*\\(\\s*\\)/i', $source)) {
                $findings[] = $this->relative($pluginPath, $path) . ': direct Core actor access is prohibited; use CorePluginApi::currentUser().';
            }


            if (preg_match('/\buse\s+App\\\\Models\\\\|\\\\App\\\\Models\\\\/i', $source)) {
                $findings[] = $this->relative($pluginPath, $path) . ': direct Core model access is prohibited; use CorePluginApi.';
            }

            if ($isMigration) {
                if (preg_match_all('/\\bSchema\\s*::\\s*(table|dropIfExists|drop)\\s*\\(\\s*[\'\"]([^\'\"]+)[\'\"]/i', $source, $tableOperations, PREG_SET_ORDER)) {
                    foreach ($tableOperations as $operation) {
                        $table = $operation[2];
                        if (!str_starts_with(strtolower($table), $prefix)) {
                            $findings[] = $this->relative($pluginPath, $path) . ': migration operation targets non-owned table [' . $table . '].';
                        }
                    }
                }

                if (preg_match('/\\bSchema\\s*::\\s*(?:table|dropIfExists|drop)\\s*\\(\\s*(?![\'\"])/i', $source)) {
                    $findings[] = $this->relative($pluginPath, $path) . ': dynamic migration table operations are not allowed.';
                }

                if (preg_match_all('/\\bSchema\\s*::\\s*rename\\s*\\(\\s*[\'\"]([^\'\"]+)[\'\"]\\s*,\\s*[\'\"]([^\'\"]+)[\'\"]/i', $source, $renames, PREG_SET_ORDER)) {
                    foreach ($renames as $rename) {
                        if (!str_starts_with(strtolower($rename[1]), $prefix) || !str_starts_with(strtolower($rename[2]), $prefix)) {
                            $findings[] = $this->relative($pluginPath, $path) . ': migration rename must stay within plugin-owned tables.';
                        }
                    }
                }

                if (preg_match('/\\bSchema\\s*::\\s*rename\\s*\\(/i', $source)
                    && !preg_match('/\\bSchema\\s*::\\s*rename\\s*\\(\\s*[\'\"][^\'\"]+[\'\"]\\s*,\\s*[\'\"][^\'\"]+[\'\"]/i', $source)) {
                    $findings[] = $this->relative($pluginPath, $path) . ': dynamic table renames are not allowed.';
                }


                        if (!str_starts_with(strtolower($table), $prefix)) {
                            $findings[] = $this->relative($pluginPath, $path) . ': migration creates non-owned table [' . $table . ']; expected prefix [' . $prefix . '].';
                        }
                    }
                }

                if (preg_match('/\bSchema\s*::\s*create\s*\(/i', $source)
                    && !preg_match('/\bSchema\s*::\s*create\s*\(\s*[\'"][^\'"]+[\'"]/i', $source)) {
                    $findings[] = $this->relative($pluginPath, $path) . ': dynamic table names are not allowed in plugin migrations.';
                }
            }
        }

        return array_values(array_unique($findings));
    }

    private function relative(string $root, string $path): string
    {
        return ltrim(substr($path, strlen(rtrim($root, DIRECTORY_SEPARATOR))), DIRECTORY_SEPARATOR);
    }
}
