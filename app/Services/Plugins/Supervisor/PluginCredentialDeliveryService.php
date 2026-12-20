<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Services\Plugins\Supervisor;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use JsonException;
use RuntimeException;
use Throwable;

/**
 * Converts Core-encrypted plugin DB configuration into a supervisor-recipient
 * HPKE envelope. It never opens a plugin database connection and never returns
 * credential material. A successful transport response is not runtime proof.
 */
final class PluginCredentialDeliveryService
{
    public function __construct(
        private readonly PluginCredentialEnvelopeService $envelopes,
        private readonly PluginSupervisorClient $supervisor,
    ) {}

    public function deliver(string $plugin): SupervisorResult
    {
        if (preg_match('/\A[A-Za-z][A-Za-z0-9_-]{0,63}\z/D', $plugin) !== 1) {
            return SupervisorResult::rejected('invalid_plugin');
        }

        try {
            $database = DB::table('plugin_database_connections')
                ->where('plugin_name', $plugin)
                ->where('requires_reconfirmation', false)
                ->first(['credential_version', 'encrypted_config']);

            $runtime = DB::table('plugin_runtime_deployments')
                ->where('plugin_name', $plugin)
                ->first(['generation', 'package_digest']);
        } catch (Throwable) {
            return SupervisorResult::unavailable();
        }

        $credentialVersion = $database === null ? false : filter_var($database->credential_version, FILTER_VALIDATE_INT);
        $generation = $runtime === null ? false : filter_var($runtime->generation, FILTER_VALIDATE_INT);

        if ($database === null || $runtime === null
            || !is_string($database->encrypted_config)
            || $credentialVersion === false || $credentialVersion < 1
            || $generation === false || $generation < 1
            || !is_string($runtime->package_digest)
            || preg_match('/\A[a-f0-9]{64}\z/D', $runtime->package_digest) !== 1) {
            return SupervisorResult::rejected('credential_or_runtime_not_ready');
        }

        $keyId = config('plugin_supervisor.credential_key_id');
        if (!is_string($keyId) || preg_match('/\A[A-Za-z0-9_-]{1,64}\z/D', $keyId) !== 1) {
            return SupervisorResult::unavailable();
        }

        $plaintext = null;
        $credentials = null;
        try {
            $plaintext = Crypt::decryptString($database->encrypted_config);
            $credentials = json_decode($plaintext, true, 32, JSON_THROW_ON_ERROR);
            if (!is_array($credentials) || $credentials === [] || array_is_list($credentials)) {
                return SupervisorResult::rejected('invalid_credential_record');
            }

            $requestId = self::uuidV4();
            $idempotencyKey = self::uuidV4();
            $context = [
                'protocol' => 1,
                'request_id' => $requestId,
                'idempotency_key' => $idempotencyKey,
                'plugin_id' => $plugin,
                'generation' => $generation,
                'package_digest' => $runtime->package_digest,
                'credential_version' => $credentialVersion,
            ];

            $envelope = $this->envelopes->seal($credentials, $keyId, $context);
            $request = SupervisorRequest::make(
                'deliver_database_credential',
                $plugin,
                $context['generation'],
                $context['package_digest'],
                $idempotencyKey,
                $context['credential_version'],
                credentialKeyId: $envelope['key_id'],
                credentialEnc: $envelope['enc'],
                credentialCiphertext: $envelope['ciphertext'],
                requestId: $requestId,
            );

            return $this->supervisor->send($request);
        } catch (JsonException) {
            return SupervisorResult::rejected('invalid_credential_record');
        } catch (Throwable) {
            // Never expose decrypt, key-store, crypto, or transport exceptions.
            return SupervisorResult::unavailable();
        } finally {
            if (is_string($plaintext) && function_exists('sodium_memzero')) {
                sodium_memzero($plaintext);
            }
            if (is_array($credentials)) {
                self::zeroCredentialValues($credentials);
            }
        }
    }

    /** @param array<string, mixed> $values */
    private static function zeroCredentialValues(array &$values): void
    {
        foreach ($values as &$value) {
            if (is_string($value) && function_exists('sodium_memzero')) {
                sodium_memzero($value);
            } elseif (is_array($value)) {
                self::zeroCredentialValues($value);
            }
        }
        unset($value);
    }

    private static function uuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = bin2hex($bytes);

        return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-'
            . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20);
    }
}
