<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

namespace App\Services;

/**
 * Compatibility registry for Core-owned test adapters.
 *
 * Production plugin callbacks are not registered in this process. Namespaced
 * plugin shortcodes are therefore rendered as unavailable until the REST
 * gateway has a healthy, trusted plugin instance to dispatch to.
 */
class PluginShortcodeManager
{
    /** @var ShortcodeManager[] */
    protected array $managers = [];

    public function getManager(string $pluginName): ShortcodeManager
    {
        if (!isset($this->managers[$pluginName])) {
            $this->managers[$pluginName] = new ShortcodeManager();
        }

        return $this->managers[$pluginName];
    }

    public function render(string $content): string
    {
        $pattern = '/\[([a-z][a-z0-9_-]*)\/([a-z][a-z0-9_-]*)([^\]]*)\](?:(.*?)\[\/\1\/\2\])?/si';

        return preg_replace_callback($pattern, function (array $matches): string {
            $pluginName = $matches[1];
            $shortcode = $matches[2];
            $attributes = $this->parseAttributes($matches[3] ?? '');
            $innerContent = $matches[4] ?? '';

            $manager = $this->managers[$pluginName] ?? null;
            if ($manager === null || !$manager->hasShortcode($shortcode)) {
                return '<span class="plugin-unavailable" data-plugin="' .
                    htmlspecialchars($pluginName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') .
                    '">Plugin unavailable</span>';
            }

            $handler = $manager->getShortcodeHandler($shortcode);
            if (!is_callable($handler)) {
                return '<span class="plugin-unavailable" data-plugin="' .
                    htmlspecialchars($pluginName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') .
                    '">Plugin unavailable</span>';
            }

            return (string) call_user_func($handler, $attributes, $innerContent);
        }, $content) ?? $content;
    }

    protected function parseAttributes(string $text): array
    {
        $attributes = [];
        preg_match_all('/([a-zA-Z0-9_-]+)="([^"]*)"/', $text, $matches, PREG_SET_ORDER);

        foreach ($matches as $match) {
            $attributes[$match[1]] = $match[2];
        }

        return $attributes;
    }
}
