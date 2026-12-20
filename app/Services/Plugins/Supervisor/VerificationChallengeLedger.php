<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Services\Plugins\Supervisor;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class VerificationChallengeLedger
{
    private const TABLE = 'plugin_runtime_challenges';
    private const MAX_TTL_SECONDS = 60;

    /**
     * Issue a scoped, single-use challenge. Only its hash is persisted.
     *
     * This ledger is not wired to a verification orchestrator or supervisor
     * response verifier. Consuming a challenge only records one-time use; it
     * does not authenticate a runtime, establish health, or authorize activation.
     */
    public function issue(
        string $pluginId,
        int $generation,
        string $packageDigest,
        int $credentialVersion,
        int $ttlSeconds = self::MAX_TTL_SECONDS,
    ): string {
        $this->assertScope($pluginId, $generation, $packageDigest, $credentialVersion);
        $this->assertCurrentDeploymentScope($pluginId, $generation, $packageDigest, $credentialVersion);

        if ($ttlSeconds < 1 || $ttlSeconds > self::MAX_TTL_SECONDS) {
            throw new InvalidArgumentException('Challenge lifetime must be between 1 and 60 seconds.');
        }

        $challenge = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $now = now();

        DB::table(self::TABLE)->insert([
            'challenge_hash' => hash('sha256', $challenge),
            'plugin_name' => $pluginId,
            'generation' => $generation,
            'package_digest' => $packageDigest,
            'credential_version' => $credentialVersion,
            'expires_at' => $now->copy()->addSeconds($ttlSeconds),
            'consumed_at' => null,
            'created_at' => $now,
        ]);

        return $challenge;
    }

    /**
     * Atomically consume a challenge only for its exact deployment scope.
     * A successful consume is one-time; wrong-scope and replay attempts fail.
     * Callers must invoke this only after validating the signed supervisor
     * response and all request/deployment bindings. A true result is not proof
     * of runtime identity or health by itself.
     */
    public function consume(
        string $challenge,
        string $pluginId,
        int $generation,
        string $packageDigest,
        int $credentialVersion,
    ): bool {
        $this->assertScope($pluginId, $generation, $packageDigest, $credentialVersion);

        if (!self::isCanonicalChallenge($challenge)) {
            return false;
        }

        return DB::table(self::TABLE)
            ->where('challenge_hash', hash('sha256', $challenge))
            ->where('plugin_name', $pluginId)
            ->where('generation', $generation)
            ->where('package_digest', $packageDigest)
            ->where('credential_version', $credentialVersion)
            ->whereNull('consumed_at')
            ->where('expires_at', '>', now())
            ->whereExists(function ($query) use ($pluginId, $generation, $packageDigest, $credentialVersion): void {
                $query->selectRaw('1')
                    ->from('plugin_runtime_deployments')
                    ->whereColumn('plugin_runtime_deployments.plugin_name', 'plugin_runtime_challenges.plugin_name')
                    ->whereColumn('plugin_runtime_deployments.generation', 'plugin_runtime_challenges.generation')
                    ->where('plugin_runtime_deployments.plugin_name', $pluginId)
                    ->where('plugin_runtime_deployments.generation', $generation)
                    ->where('plugin_runtime_deployments.package_digest', $packageDigest)
                    ->where('plugin_runtime_deployments.credential_version', $credentialVersion);
            })
            ->update(['consumed_at' => now()]) === 1;
    }

    private function assertCurrentDeploymentScope(
        string $pluginId,
        int $generation,
        string $packageDigest,
        int $credentialVersion,
    ): void {
        if (!$this->hasCurrentDeploymentScope($pluginId, $generation, $packageDigest, $credentialVersion)) {
            throw new InvalidArgumentException('Challenge scope does not match the current plugin deployment.');
        }
    }

    private function hasCurrentDeploymentScope(
        string $pluginId,
        int $generation,
        string $packageDigest,
        int $credentialVersion,
    ): bool {
        return DB::table('plugin_runtime_deployments')
            ->where('plugin_name', $pluginId)
            ->where('generation', $generation)
            ->where('package_digest', $packageDigest)
            ->where('credential_version', $credentialVersion)
            ->exists();
    }

    private function assertScope(
        string $pluginId,
        int $generation,
        string $packageDigest,
        int $credentialVersion,
    ): void {
        if (preg_match('/\A[A-Za-z][A-Za-z0-9_-]{0,63}\z/D', $pluginId) !== 1
            || $generation < 0
            || preg_match('/\A[a-f0-9]{64}\z/D', $packageDigest) !== 1
            || $credentialVersion < 1) {
            throw new InvalidArgumentException('Invalid verification challenge scope.');
        }
    }

    private static function isCanonicalChallenge(string $challenge): bool
    {
        $decoded = base64_decode(strtr($challenge, '-_', '+/'), true);

        return $decoded !== false
            && strlen($decoded) === 32
            && rtrim(strtr(base64_encode($decoded), '+/', '-_'), '=') === $challenge;
    }
}
