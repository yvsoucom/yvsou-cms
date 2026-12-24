<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class PluginInstanceCredentialService
{
    /** Register an independent REST instance. The returned secret is shown only to the caller once. */
    public function register(string $plugin, string $instanceId, string $endpoint, ?string $version = null): string
    {
        $this->validateIdentity($plugin, $instanceId);
        $this->validateEndpoint($endpoint);
        $secret = $this->generateSecret();

        DB::transaction(function () use ($plugin, $instanceId, $endpoint, $version, $secret): void {
            DB::table('plugin_instances')->insert([
                'plugin' => $plugin,
                'instance_id' => $instanceId,
                'endpoint' => rtrim($endpoint, '/'),
                'version' => $version,
                'credential_encrypted' => Crypt::encryptString($secret),
                'enabled' => false,
                'status' => 'registered',
                'health_status' => 'unknown',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('plugin_instance_credentials')->insert([
                'plugin' => $plugin,
                'instance_id' => $instanceId,
                'credential_hash' => hash('sha256', $secret),
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return $secret;
    }

    /** Rotate the credential. The new plaintext is returned once; the old secret immediately stops authenticating. */
    public function rotate(string $plugin, string $instanceId): string
    {
        $this->validateIdentity($plugin, $instanceId);
        $secret = $this->generateSecret();

        DB::transaction(function () use ($plugin, $instanceId, $secret): void {
            $instance = DB::table('plugin_instances')
                ->where('plugin', $plugin)->where('instance_id', $instanceId)
                ->lockForUpdate()->first();
            $credential = DB::table('plugin_instance_credentials')
                ->where('plugin', $plugin)->where('instance_id', $instanceId)
                ->where('status', 'active')->lockForUpdate()->first();

            if ($instance === null || $credential === null || $instance->status !== 'registered') {
                throw new RuntimeException('No active registered plugin credential can be rotated.');
            }

            DB::table('plugin_instances')->where('id', $instance->id)->update([
                'credential_encrypted' => Crypt::encryptString($secret),
                'enabled' => false,
                'health_status' => 'unknown',
                'last_healthy_at' => null,
                'updated_at' => now(),
            ]);
            DB::table('plugin_instance_credentials')->where('id', $credential->id)->update([
                'credential_hash' => hash('sha256', $secret),
                'rotated_at' => now(),
                'last_used_at' => null,
                'updated_at' => now(),
            ]);
        });

        return $secret;
    }

    public function secretFor(string $plugin, string $instanceId): string
    {
        $instance = DB::table('plugin_instances')
            ->where('plugin', $plugin)->where('instance_id', $instanceId)
            ->where('status', 'registered')->first(['credential_encrypted']);

        if ($instance === null || !is_string($instance->credential_encrypted) || $instance->credential_encrypted === '') {
            throw new RuntimeException('Plugin instance credential is unavailable.');
        }

        try {
            return Crypt::decryptString($instance->credential_encrypted);
        } catch (\Throwable $exception) {
            report($exception);
            throw new RuntimeException('Plugin instance credential could not be decrypted.', 0, $exception);
        }
    }

    public function revoke(string $plugin, string $instanceId): void
    {
        $this->validateIdentity($plugin, $instanceId);
        DB::transaction(function () use ($plugin, $instanceId): void {
            DB::table('plugin_instances')->where('plugin', $plugin)->where('instance_id', $instanceId)->update([
                'status' => 'revoked',
                'enabled' => false,
                'credential_encrypted' => null,
                'health_status' => 'unhealthy',
                'last_error' => 'Credential revoked',
                'updated_at' => now(),
            ]);
            DB::table('plugin_instance_credentials')->where('plugin', $plugin)
                ->where('instance_id', $instanceId)->where('status', 'active')->update([
                    'status' => 'revoked',
                    'revoked_at' => now(),
                    'updated_at' => now(),
                ]);
        });
    }

    public function authenticate(string $plugin, string $instanceId, string $secret): bool
    {
        if ($secret === '' || strlen($secret) > 128) {
            return false;
        }
        try {
            $this->validateIdentity($plugin, $instanceId);
        } catch (\InvalidArgumentException) {
            return false;
        }

        return DB::transaction(function () use ($plugin, $instanceId, $secret): bool {
            $instance = DB::table('plugin_instances')
                ->where('plugin', $plugin)->where('instance_id', $instanceId)
                ->where('status', 'registered')->where('enabled', true)
                ->lockForUpdate()->first(['id']);

            if ($instance === null) {
                return false;
            }

            $credential = DB::table('plugin_instance_credentials')
                ->where('plugin', $plugin)->where('instance_id', $instanceId)
                ->where('status', 'active')->lockForUpdate()->first(['id', 'credential_hash']);

            if ($credential === null || !hash_equals((string) $credential->credential_hash, hash('sha256', $secret))) {
                return false;
            }

            DB::table('plugin_instance_credentials')->where('id', $credential->id)
                ->where('status', 'active')->update(['last_used_at' => now(), 'updated_at' => now()]);
            return true;
        });
    }

    private function generateSecret(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    private function validateIdentity(string $plugin, string $instanceId): void
    {
        if (!preg_match('/^[a-z][a-z0-9_-]{1,63}$/', $plugin)
            || !preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{0,127}$/', $instanceId)) {
            throw new \InvalidArgumentException('Invalid plugin instance identity.');
        }
    }

    private function validateEndpoint(string $endpoint): void
    {
        $url = parse_url($endpoint);
        $host = strtolower((string) ($url['host'] ?? ''));
        $local = in_array($host, ['localhost', '127.0.0.1', '::1'], true);
        if (!is_array($url) || empty($url['host']) || isset($url['user']) || isset($url['pass'])
            || isset($url['query']) || isset($url['fragment'])
            || !(($url['scheme'] ?? null) === 'https' || (($url['scheme'] ?? null) === 'http' && $local))) {
            throw new \InvalidArgumentException('Plugin endpoint must use HTTPS; HTTP is allowed only for loopback deployments.');
        }
    }
}
