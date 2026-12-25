<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);

namespace App\Services;

use App\Contracts\Plugins\PluginProcessBackend;
use App\Data\Plugins\VerifiedPluginProcess;
use RuntimeException;

/**
 * Process-local authority for plugin runtime registration.
 *
 * Lifecycle mutations enter through the typed PluginProcessBackend contract.
 * Local and remote adapters must independently attest process identity and
 * generation. Never derive attestations from plugin HTTP request data. A new
 * Core lifecycle owner starts empty and rebuilds from trusted backend discovery.
 */
final class PluginSupervisorManager
{
    /** @var array<string, array<string, mixed>> */
    private array $instances = [];

    /**
     * Start an independently isolated plugin process through a trusted backend.
     * The backend resolves executable and configuration data from trusted state.
     *
     * @return array{instance_id:string,plugin:string,deployment_type:string,state:string}
     */
    public function startInstance(PluginProcessBackend $backend, string $instanceId): array
    {
        $process = $backend->start($instanceId);
        if (!$process instanceof VerifiedPluginProcess || !hash_equals($instanceId, $process->instanceId)) {
            throw new RuntimeException('Process backend returned an invalid instance attestation.');
        }

        $this->observeVerifiedInstance($process);

        return [
            'instance_id' => $process->instanceId,
            'plugin' => $process->plugin,
            'deployment_type' => $process->deploymentType,
            'state' => 'running',
        ];
    }

    /** Rebuild runtime state only from trusted backend discovery results. */
    public function reconcile(PluginProcessBackend $backend): int
    {
        $observed = 0;
        $discoveredIds = [];
        foreach ($backend->discover() as $process) {
            if (!$process instanceof VerifiedPluginProcess) {
                throw new RuntimeException('Process backend returned an invalid discovery record.');
            }
            $this->observeVerifiedInstance($process);
            $discoveredIds[$process->instanceId] = true;
            $observed++;
        }

        // Discovery is authoritative: instances no longer reported by the
        // trusted backend lose their runtime registration and challenge.
        foreach (array_keys($this->instances) as $instanceId) {
            if (!isset($discoveredIds[$instanceId])) {
                $this->revoke($instanceId);
            }
        }

        return $observed;
    }

    /** Revoke runtime identity only after the backend confirms process stop. */
    public function stopInstance(PluginProcessBackend $backend, string $instanceId): void
    {
        $backend->stop($instanceId);
        $this->revoke($instanceId);
    }

    private function observeVerifiedInstance(VerifiedPluginProcess $process): void
    {
        $instanceId = $process->instanceId;
        $plugin = $process->plugin;
        $processGeneration = $process->processGeneration;
        $scopes = $process->scopes;
        $deploymentType = $process->deploymentType;
        $this->assertIdentifier($instanceId, 'instance ID');
        $this->assertIdentifier($processGeneration, 'process generation');

        $normalizedScopes = [];
        foreach ($scopes as $scope) {
            if (!is_string($scope) || !preg_match('/\A[a-z][a-z0-9.*_-]{0,95}\z/D', $scope)) {
                throw new RuntimeException('Invalid plugin scope.');
            }
            $normalizedScopes[$scope] = true;
        }

        $current = $this->instances[$instanceId] ?? null;
        if (is_array($current) && hash_equals(
            (string) ($current['process_generation'] ?? ''),
            $processGeneration,
        )) {
            if (!hash_equals((string) ($current['plugin'] ?? ''), $plugin)) {
                throw new RuntimeException('A process generation cannot change plugin identity.');
            }
            if (($current['deployment_type'] ?? 'local') !== $deploymentType) {
                throw new RuntimeException('A process generation cannot change deployment type.');
            }
            $current['scopes'] = array_keys($normalizedScopes);
            $this->instances[$instanceId] = $current;
            return;
        }

        // A new process generation invalidates the old challenge and key session.
        $this->instances[$instanceId] = [
            'instance_id' => $instanceId,
            'plugin' => $plugin,
            'process_generation' => $processGeneration,
            'deployment_type' => $deploymentType,
            'scopes' => array_keys($normalizedScopes),
            'state' => 'running',
            'key_id' => null,
            'public_key' => null,
            'challenge' => null,
            'registered_at' => null,
        ];
    }

    /**
     * Issue a one-time challenge to the verified isolated process. The
     * returned challenge must never be logged or exposed to another instance.
     *
     * @return array{challenge_id:string,challenge:string,expires_at:int}
     */
    public function issueRegistrationChallenge(string $instanceId, int $ttlSeconds = 60): array
    {
        $this->assertIdentifier($instanceId, 'instance ID');
        if ($ttlSeconds < 10 || $ttlSeconds > 300) {
            throw new RuntimeException('Invalid registration challenge lifetime.');
        }

        $instance = $this->instances[$instanceId] ?? null;
        if (!is_array($instance) || ($instance['state'] ?? null) !== 'running') {
            throw new RuntimeException('Plugin process is not eligible for registration.');
        }

        $challengeId = self::base64UrlEncode(random_bytes(18));
        $challenge = self::base64UrlEncode(random_bytes(32));
        $expiresAt = time() + $ttlSeconds;
        $instance['challenge'] = [
            'id' => $challengeId,
            'value_hash' => hash('sha256', $challenge),
            'expires_at' => $expiresAt,
        ];
        $instance['state'] = 'challenged';
        $this->instances[$instanceId] = $instance;

        return [
            'challenge_id' => $challengeId,
            'challenge' => $challenge,
            'expires_at' => $expiresAt,
        ];
    }

    /**
     * Verify proof of possession for the exact process generation that received
     * the challenge. This accepts a key binding only; token issuance and Core
     * receipt acknowledgement are deliberately separate future steps.
     *
     * @return array{instance_id:string,plugin:string,key_id:string,scopes:array,state:string}
     */
    public function acceptRegistrationProof(
        string $instanceId,
        string $challengeId,
        string $challenge,
        string $publicKey,
        string $signature,
    ): array {
        $this->assertIdentifier($instanceId, 'instance ID');
        $instance = $this->instances[$instanceId] ?? null;
        $pending = is_array($instance) ? ($instance['challenge'] ?? null) : null;
        if (!is_array($pending)
            || ($instance['state'] ?? null) !== 'challenged'
            || !is_string($pending['id'] ?? null)
            || !hash_equals($pending['id'], $challengeId)
            || !is_int($pending['expires_at'] ?? null)
            || $pending['expires_at'] < time()
            || !is_string($pending['value_hash'] ?? null)
            || !hash_equals($pending['value_hash'], hash('sha256', $challenge))) {
            throw new RuntimeException('Registration challenge is invalid or expired.');
        }

        $decodedKey = self::base64UrlDecode($publicKey);
        $decodedSignature = self::base64UrlDecode($signature);
        if ($decodedKey === null || strlen($decodedKey) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES
            || $decodedSignature === null || strlen($decodedSignature) !== SODIUM_CRYPTO_SIGN_BYTES) {
            throw new RuntimeException('Invalid plugin registration key or signature.');
        }

        $transcript = json_encode([
            'version' => 'yvsou-plugin-registration-v1',
            'instance_id' => $instanceId,
            'plugin' => $instance['plugin'],
            'process_generation' => $instance['process_generation'],
            'challenge_id' => $challengeId,
            'challenge' => $challenge,
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        if (!sodium_crypto_sign_verify_detached($decodedSignature, $transcript, $decodedKey)) {
            throw new RuntimeException('Plugin registration proof failed.');
        }

        $keyId = substr(hash('sha256', $decodedKey), 0, 32);
        $instance['key_id'] = $keyId;
        $instance['public_key'] = $decodedKey;
        $instance['challenge'] = null;
        $instance['state'] = 'registered';
        $instance['registered_at'] = time();
        $this->instances[$instanceId] = $instance;

        return [
            'instance_id' => $instanceId,
            'plugin' => $instance['plugin'],
            'key_id' => $keyId,
            'scopes' => $instance['scopes'],
            'state' => 'registered',
        ];
    }

    public function isRegistered(string $instanceId, string $processGeneration, string $keyId): bool
    {
        $instance = $this->instances[$instanceId] ?? null;
        return is_array($instance)
            && ($instance['state'] ?? null) === 'registered'
            && is_string($instance['process_generation'] ?? null)
            && hash_equals($instance['process_generation'], $processGeneration)
            && is_string($instance['key_id'] ?? null)
            && hash_equals($instance['key_id'], $keyId);
    }

    public function revoke(string $instanceId): void
    {
        unset($this->instances[$instanceId]);
    }

    /** @return array<string, mixed>|null Internal snapshot; never serialize to public API. */
    public function instance(string $instanceId): ?array
    {
        return $this->instances[$instanceId] ?? null;
    }

    private function assertIdentifier(string $value, string $label): void
    {
        if (!preg_match('/\A[A-Za-z0-9][A-Za-z0-9._:-]{0,127}\z/D', $value)) {
            throw new RuntimeException('Invalid ' . $label . '.');
        }
    }

    private static function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private static function base64UrlDecode(string $value): ?string
    {
        if ($value === '' || !preg_match('/\A[A-Za-z0-9_-]+\z/D', $value)) {
            return null;
        }
        $decoded = base64_decode(strtr($value, '-_', '+/') . str_repeat('=', (4 - strlen($value) % 4) % 4), true);
        return is_string($decoded) ? $decoded : null;
    }
}
