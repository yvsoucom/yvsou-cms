<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);
namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Auth;

final class PluginShortcodeManager
{
    public function __construct(private readonly PluginServiceGatewayContract $gateway, private readonly PluginDelegationService $delegations, private readonly PluginDelegationSessionService $sessions) {}

    public function render(string $content, array $context = []): string
    {
        $pattern = '/\[([a-z][a-z0-9_-]{1,63})\/([a-z][a-z0-9_-]{1,63})([^\]]*)\](?:(.*?)\[\/\1\/\2\])?/si';
        return preg_replace_callback($pattern, function (array $m): string {
            $plugin = $m[1]; $tag = $m[2]; $user = Auth::user();
            if (!$user instanceof User) return $this->unavailable($plugin);
            $token = null;
            try {
                $token = $this->delegations->issue($user, $plugin, ['shortcodes.render'], 'shortcode:' . $tag);
                $result = $this->gateway->post($plugin, 'shortcodes/render', [
                    'tag' => $tag, 'attributes' => $this->parseAttributes($m[3] ?? ''), 'content' => $m[4] ?? '',
                ], $token, $sessionHandle);
                if (!isset($result['html']) || !is_string($result['html']) || strlen($result['html']) > 131072) return $this->unavailable($plugin);
                return (new \HTMLPurifier())->purify($result['html']);
            } catch (\Throwable $e) {
                report($e); return $this->unavailable($plugin);
            } finally {
                if (is_string($token)) $this->delegations->discard($token, $plugin);\n                if (is_string($sessionHandle)) $this->sessions->revoke($sessionHandle);
            }
        }, $content) ?? $content;
    }

    private function parseAttributes(string $text): array
    {
        $attributes = [];
        preg_match_all('/([a-zA-Z0-9_-]+)="([^"]*)"/', $text, $matches, PREG_SET_ORDER);
        foreach ($matches as $match) $attributes[$match[1]] = $match[2];
        return $attributes;
    }

    private function unavailable(string $plugin): string
    {
        return '<span class="plugin-unavailable" data-plugin="' . htmlspecialchars($plugin, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">Plugin unavailable</span>';
    }
}
