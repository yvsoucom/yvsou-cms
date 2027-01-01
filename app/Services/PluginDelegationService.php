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
    public function issue(User $user, string $plugin, array $scopes, int $ttlSeconds = 60): string
    {
        if (!preg_match('/\A[a-z][a-z0-9_-]{1,63}\z/D', $plugin)
            || $scopes === [] || $ttlSeconds < 10 || $ttlSeconds > 300) {
            throw new InvalidArgumentException('Invalid plugin delegation request.');
        }
        foreach ($scopes as $scope) {
            if (!is_string($scope) || !in_array($scope, ['shortcodes.render', 'filters.apply'], true)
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
                'expires_at' => date(DATE_ATOM, (int) $record['expires_at']),
            ];
        } catch (\Throwable $exception) {
            report($exception);
            return null;
        }
    }
}
