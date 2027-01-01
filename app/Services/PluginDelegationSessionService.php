<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use App\Security\PluginDelegationSessionFileStore;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use RuntimeException;

final class PluginDelegationSessionService
{
    public function __construct(
        private readonly PluginRegistrationService $registrations,
        private readonly PluginDelegationSessionFileStore $sessions,
        private readonly PluginDelegationService $delegations,
    ) {}

    public function create(User $user, string $plugin, int $ttlSeconds = 300): string
    {
        if (!preg_match('/\A[a-z][a-z0-9_-]{1,63}\z/D', $plugin) || $ttlSeconds < 30 || $ttlSeconds > 600) {
            throw new RuntimeException('Invalid delegation session request.');
        }
        $service = null;
        foreach (['shortcodes.render', 'filters.apply'] as $scope) {
            $service = $this->registrations->enabledService($plugin, $scope);
            if (is_array($service)) break;
        }
        if (!is_array($service)) throw new RuntimeException('Plugin is not enabled.');
        $identity = $this->registrations->enabledIdentity((string) $service['registration_id'], (string) $service['key_id']);
        if (!is_array($identity)) throw new RuntimeException('Plugin identity is no longer enabled.');

        $handle = Str::random(80);
        $this->sessions->put(hash('sha256', $handle), [
            'registration_id' => (string) $identity['id'],
            'key_id' => (string) $identity['key_id'],
            'plugin' => $plugin,
            'subject_id' => (int) $user->getAuthIdentifier(),
            'credential_generation' => (int) $identity['credential_generation'],
            'scopes' => array_values((array) $identity['scopes']),
            'expires_at' => time() + $ttlSeconds,
        ]);
        return $handle;
    }

    public function revoke(string $handle): void
    {
        if ($handle !== '' && strlen($handle) <= 256) $this->sessions->delete(hash('sha256', $handle));
    }

    public function issueToken(string $handle, array $pluginIdentity, string $pluginNamespace, string $operation, string $resource): string
    {
        if ($handle === '' || strlen($handle) > 256 || !preg_match('/\A[A-Za-z0-9_-]{32,256}\z/D', $handle)) {
            throw new RuntimeException('Invalid delegation session handle.');
        }
        $scope = $operation;
        if (!preg_match('/\\A[a-z][a-z0-9._-]{0,95}\\z/D', $scope)) {
            throw new RuntimeException('Unsupported delegated operation scope.');
        }
        $resourceValid = in_array($scope, ['shortcodes.render', 'filters.apply'], true)
            ? (($scope === 'shortcodes.render' && str_starts_with($resource, 'shortcode:'))
                || ($scope === 'filters.apply' && str_starts_with($resource, 'filter:')))
                && (bool) preg_match('/\\A(?:shortcode|filter):[a-z][a-z0-9_-]{0,63}\\z/D', $resource)
            : (bool) preg_match('~\\Aapi:(?:GET|POST|PUT|PATCH|DELETE):/api/v1/[A-Za-z0-9_/-]+\\z~D', $resource);
        if (!$resourceValid) throw new RuntimeException('Delegation resource does not match the operation.');


        $record = $this->sessions->get(hash('sha256', $handle));
        if (!is_array($record)
            || !hash_equals((string) ($record['registration_id'] ?? ''), (string) ($pluginIdentity['id'] ?? ''))
            || !hash_equals((string) ($record['key_id'] ?? ''), (string) ($pluginIdentity['key_id'] ?? ''))
            || !hash_equals((string) ($record['plugin'] ?? ''), $pluginNamespace)) {
            throw new RuntimeException('Delegation session does not belong to this plugin identity.');
        }

        $identity = $this->registrations->enabledIdentity((string) $record['registration_id'], (string) $record['key_id']);
        if (!is_array($identity) || (int) $record['credential_generation'] !== (int) $identity['credential_generation']
            || !in_array($scope, (array) $identity['scopes'], true)
            || !in_array($scope, (array) ($record['scopes'] ?? []), true)) {
            throw new RuntimeException('Plugin is disabled, revoked, or lacks the approved scope.');
        }

        $user = User::query()->find((int) $record['subject_id']);
        if (!$user instanceof User || !Gate::forUser($user)->allows('plugin.api', [$record['plugin'], $operation, $resource])) {
            throw new RuntimeException('Core user authorization denied this plugin operation.');
        }

        return $this->delegations->issue($user, (string) $record['plugin'], [$scope], $resource, 60);
    }
}
