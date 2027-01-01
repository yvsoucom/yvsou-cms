<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);
namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class PluginServiceGateway implements PluginServiceGatewayContract
{
    private const MAX_RESPONSE_BYTES = 262144;

    public function __construct(private readonly PluginRegistrationService $registrations) {}

    public function post(string $plugin, string $operation, array $payload, string $delegationToken, ?string $delegationSessionHandle = null): array
    {
        if (!preg_match('/\A[a-z][a-z0-9_-]{1,63}\z/D', $plugin) || $delegationToken === '') {
            throw new RuntimeException('Invalid plugin request.');
        }
        [$path, $scope] = match ($operation) {
            'shortcodes/render' => [config('plugins.shortcode_path'), 'shortcodes.render'],
            'filters/apply' => [config('plugins.filter_path'), 'filters.apply'],
            'menu/tree' => [config('plugins.menu_path'), 'menus.read'],
            'actions/execute' => [config('plugins.action_path'), 'actions.execute'],
            default => throw new RuntimeException('Unsupported plugin operation.'),
        };
        $service = $this->registrations->enabledService($plugin, $scope);
        $base = is_array($service) ? ($service['endpoint'] ?? null) : null;
        if (!is_string($base) || !$this->validBaseUrl($base)) {
            throw new RuntimeException('Plugin is not registered, enabled, scoped, or has no valid endpoint.');
        }

        try {
            $request = Http::acceptJson()->asJson()->withToken($delegationToken);
            if (is_string($delegationSessionHandle) && $delegationSessionHandle !== '') {
                $request = $request->withHeaders(['X-Plugin-Delegation-Session' => $delegationSessionHandle]);
            }
            $response = $request
                ->connectTimeout((int) config('plugins.connect_timeout', 2))
                ->timeout((int) config('plugins.timeout', 4))
                ->withOptions(['allow_redirects' => false, 'verify' => true])
                ->post(rtrim($base, '/') . $path, $payload);
        } catch (ConnectionException $exception) {
            report($exception);
            throw new RuntimeException('Plugin service is unavailable for this request.', 0, $exception);
        }

        if (!$response->successful() || strlen($response->body()) > self::MAX_RESPONSE_BYTES
            || !str_contains(strtolower((string) $response->header('Content-Type')), 'application/json')) {
            throw new RuntimeException('Plugin service returned an invalid response.');
        }
        $data = $response->json();
        if (!is_array($data)) throw new RuntimeException('Plugin service returned malformed JSON.');
        return $data;
    }

    private function validBaseUrl(string $url): bool
    {
        $parts = parse_url($url);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) return false;
        if (strtolower($parts['scheme']) !== 'https') return false;
        $host = strtolower($parts['host']);
        $allowed = array_map('strtolower', (array) config('remote_api.allowed_hosts', []));
        return in_array($host, $allowed, true);
    }
}
