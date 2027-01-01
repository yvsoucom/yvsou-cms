<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use App\Security\PluginCredentialFileStore;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class PluginDelegationService
{
    public function __construct(
        private readonly PluginRegistrationService $registrations,
        private readonly PluginCredentialFileStore $store,
    ) {}

    /** @param list<string> $scopes */
    public function issue(User $user, string $plugin, array $scopes, string $resource, int $ttlSeconds = 60): string
    {
        if (!preg_match('/\A[a-z][a-z0-9_-]{1,63}\z/D', $plugin)
            || $scopes === [] || $ttlSeconds < 10 || $ttlSeconds > 300
            || count($scopes) !== 1 || !is_string($scopes[0] ?? null)) {
            throw new InvalidArgumentException('Invalid plugin delegation request.');
        }
        $scope = $scopes[0];
        $resourceValid = in_array($scope, ['shortcodes.render', 'filters.apply'], true)
            ? (($scope === 'shortcodes.render' && str_starts_with($resource, 'shortcode:'))
                || ($scope === 'filters.apply' && str_starts_with($resource, 'filter:')))
                && (bool) preg_match('/\\A(?:shortcode|filter):[a-z][a-z0-9_-]{0,63}\\z/D', $resource)
            : ($scope === 'menus.read' ? $resource === 'menu:tree'
                : ($scope === 'actions.execute'
                    ? (bool) preg_match('/\\Aaction:[a-z][a-z0-9_-]{0,63}\\z/D', $resource)
                    : (bool) preg_match('~\\Aapi:(?:GET|POST|PUT|PATCH|DELETE):/api/v1/[A-Za-z0-9_/-]+\\z~D', $resource)));
        if (!$resourceValid) {
            throw new InvalidArgumentException('Delegation resource does not match the requested operation.');
        }
        foreach ($scopes as $scope) {
            if (!is_string($scope) || !preg_match('/\A[a-z][a-z0-9._-]{0,95}\z/D', $scope)
                || $this->registrations->enabledService($plugin, $scope) === null) {
                throw new InvalidArgumentException('Plugin is not enabled for the requested delegation scope.');
            }
        }

        $scopes = array_values(array_unique($scopes));
        $service = $this->registrations->enabledService($plugin, $scopes[0]);
        if (!is_array($service)) {
            throw new InvalidArgumentException('Plugin registration is not enabled.');
        }
        $identity = $this->registrations->enabledIdentity(
            (string) $service['registration_id'],
            (string) $service['key_id'],
        );
        if (!is_array($identity)) {
            throw new InvalidArgumentException('Plugin registration is no longer enabled.');
        }

        $plain = Str::random(80);
        $this->store->putDelegation(hash('sha256', $plain), [
            'registration_id' => $identity['id'],
            'key_id' => $identity['key_id'],
            'audience' => $plugin,
            'subject_id' => (int) $user->getAuthIdentifier(),
            'scopes' => $scopes,
            'operation' => $scopes[0],
            'resource' => $resource,
            'credential_generation' => (int) $identity['credential_generation'],
            'expires_at' => time() + $ttlSeconds,
        ]);
        return $plain;
    }

    public function discard(string $plainToken, string $plugin): void
    {
        if ($plainToken === '' || !preg_match('/\A[a-z][a-z0-9_-]{1,63}\z/D', $plugin)) return;
        try {
            $this->store->consumeDelegation(hash('sha256', $plainToken), $plugin);
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    public function consume(string $plainToken, string $plugin): ?array
    {
        if ($plainToken === '' || strlen($plainToken) > 256
            || !preg_match('/\A[a-z][a-z0-9_-]{1,63}\z/D', $plugin)) return null;

        try {
            $record = $this->store->consumeDelegation(hash('sha256', $plainToken), $plugin);
            if (!is_array($record)) return null;

            $identity = $this->registrations->enabledIdentity(
                (string) $record['registration_id'],
                (string) $record['key_id'],
            );
            if (!$identity
                || (int) $record['credential_generation'] !== (int) $identity['credential_generation']
                || array_diff($record['scopes'], $identity['scopes']) !== []) {
                return null;
            }

            return [
                'subject_id' => (int) $record['subject_id'],
                'plugin' => $plugin,
                'scopes' => array_values($record['scopes']),
                'operation' => (string) ($record['operation'] ?? ''),
                'resource' => (string) ($record['resource'] ?? ''),
                'expires_at' => date(DATE_ATOM, (int) $record['expires_at']),
            ];
        } catch (\Throwable $exception) {
            report($exception);
            return null;
        }
    }
}
