<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-FileContributor: Lican Huang
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

namespace App\Providers;

use App\Contracts\Plugins\CorePluginApi;
use App\Services\Plugins\CorePluginApiService;
use App\Services\Plugins\PluginSecurityAuditor;

use Illuminate\Support\ServiceProvider;
use Throwable;

class PluginServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // The supported plugin API is intentionally read-only and returns scalar DTOs.
        $this->app->singleton(CorePluginApi::class, CorePluginApiService::class);

        $pluginPath = base_path('plugins');
        if (!is_dir($pluginPath)) {
            return;
        }

        foreach (glob($pluginPath . '/*/src/*ServiceProvider.php') ?: [] as $providerPath) {
            try {
                $pluginRoot = dirname(dirname($providerPath));
                if (!is_file($pluginRoot . '/enabled.flag')) {
                    continue;
                }

                $pluginName = basename($pluginRoot);
                $findings = $this->app->make(PluginSecurityAuditor::class)->audit($pluginRoot, $pluginName);
                if ($findings !== []) {
                    logger()->error("Plugin [{$pluginName}] failed the Core data access audit.", ['findings' => $findings]);
                    continue;
                }

                $providerClass = $this->getProviderClassFromFile($providerPath);
                if ($providerClass === null) {
                    logger()->warning("Skipping plugin provider without a discoverable class: [{$providerPath}]");
                    continue;
                }

                require_once $providerPath;
                if (!class_exists($providerClass)) {
                    logger()->warning("Plugin service provider class [{$providerClass}] was not declared by [{$providerPath}]");
                    continue;
                }

                if (!is_subclass_of($providerClass, ServiceProvider::class)) {
                    logger()->warning("Plugin class [{$providerClass}] is not a Laravel service provider.");
                    continue;
                }

                $this->app->register($providerClass);

                $pluginRoot = dirname(dirname($providerPath));
                $langPath = $pluginRoot . '/resources/lang';
                if (is_dir($langPath)) {
                    $this->loadTranslationsFrom($langPath, basename($pluginRoot));
                }
            } catch (Throwable $exception) {
                // A missing, incompatible, or broken optional extension must not prevent
                // the CMS core from booting.
                logger()->warning("Optional plugin provider skipped [{$providerPath}]: " . $exception->getMessage());
                report($exception);
            }
        }
    }

    private function getProviderClassFromFile(string $path): ?string
    {
        $source = file_get_contents($path);
        if ($source === false) {
            return null;
        }

        $tokens = token_get_all($source);
        $namespace = '';
        $className = null;

        for ($i = 0, $count = count($tokens); $i < $count; $i++) {
            $token = $tokens[$i];

            if (is_array($token) && $token[0] === T_NAMESPACE) {
                $namespaceParts = [];
                for ($i++; $i < $count; $i++) {
                    $part = $tokens[$i];
                    if ($part === ';' || $part === '{') {
                        break;
                    }
                    if (is_array($part) && in_array($part[0], [T_STRING, T_NAME_QUALIFIED, T_NS_SEPARATOR], true)) {
                        $namespaceParts[] = $part[1];
                    }
                }
                $namespace = implode('', $namespaceParts);
                continue;
            }

            if (is_array($token) && $token[0] === T_CLASS) {
                $previous = $i - 1;
                while ($previous >= 0 && is_array($tokens[$previous])
                    && in_array($tokens[$previous][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                    $previous--;
                }
                if ($previous >= 0 && is_array($tokens[$previous])
                    && in_array($tokens[$previous][0], [T_NEW, T_DOUBLE_COLON], true)) {
                    continue;
                }

                for ($j = $i + 1; $j < $count; $j++) {
                    if (is_array($tokens[$j]) && $tokens[$j][0] === T_STRING) {
                        $className = $tokens[$j][1];
                        break 2;
                    }
                }
            }
        }

        if ($className === null) {
            return null;
        }

        return $namespace === '' ? $className : $namespace . '\\' . $className;
    }
}
