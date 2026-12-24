<?php
/**
 * SPDX-FileCopyrightText: 2025-2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */
declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Auth;

final class PluginShortcodeManager
{
    public function __construct(
        private readonly PluginServiceGatewayContract $gateway,
        private readonly ApiTokenService $tokens,
        private readonly PluginSupervisorManager $supervisor,
    ) {
    }

    public function render(string $content, array $context = []): string
    {
        $pattern = '/\\[([a-z][a-z0-9_-]{1,63})\\/([a-z][a-z0-9_-]{1,63})([^\\]]*)\\](?:(.*?)\\[\\/\\1\\/\\2\\])?/si';

        return preg_replace_callback($pattern, function (array $matches): string {
            $plugin = $matches[1];
            $tag = $matches[2];
            $user = Auth::user();

            if (!$user instanceof User) {
                return $this->unavailable($plugin);
            }

            $token = null;
            try {
                $instance = $this->supervisor->getRunningInstance($plugin);
                $instanceId = $instance['instance_id'];
                $token = $this->tokens->issueDelegation($user, $plugin, ['shortcodes.render'], $instanceId);
                $result = $this->gateway->post($plugin, 'shortcodes/render', [
                    'tag' => $tag,
                    'attributes' => $this->parseAttributes($matches[3] ?? ''),
                    'content' => $matches[4] ?? '',
                ], $token, $instanceId);

                if (!isset($result['html']) || !is_string($result['html']) || strlen($result['html']) > 131072) {
                    return $this->unavailable($plugin);
                }

                return (new \HTMLPurifier())->purify($result['html']);
            } catch (\Throwable $exception) {
                report($exception);
                return $this->unavailable($plugin);
            } finally {
                if (is_string($token)) {
                    $this->tokens->revoke($token);
                }
            }
        }, $content) ?? $content;
    }

    private function parseAttributes(string $text): array
    {
        $attributes = [];
        preg_match_all('/([a-zA-Z0-9_-]+)="([^"]*)"/', $text, $matches, PREG_SET_ORDER);
        foreach ($matches as $match) {
            $attributes[$match[1]] = $match[2];
        }
        return $attributes;
    }

    private function unavailable(string $plugin): string
    {
        return '<span class="plugin-unavailable" data-plugin="' .
            htmlspecialchars($plugin, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') .
            '">Plugin unavailable</span>';
    }
}
