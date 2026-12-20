<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Services\Plugins\Supervisor;

use InvalidArgumentException;
use RuntimeException;
use SodiumException;
use Throwable;

final class PluginCredentialEnvelopeEncryptor
{
    private const HPKE_INFO = 'YVSOU-CMS plugin credential delivery v1';
    private const KEM_SUITE_ID = "KEM\x00\x20";
    private const HPKE_SUITE_ID = "HPKE\x00\x20\x00\x01\x00\x02";

    public function __construct(private readonly SupervisorCredentialKeyStore $keys) {}

    /**
     * Encrypt the plugin's own database connection settings to a pinned
     * supervisor X25519 key. Plaintext is never returned or logged.
     *
     * Context fields are protocol, request_id, idempotency_key, plugin_id,
     * generation, package_digest, and credential_version.
     *
     * @return array{key_id:string,enc:string,ciphertext:string}
     */
    public function encrypt(array $credentials, array $context, string $keyId): array
    {
        if (!extension_loaded('sodium') || !function_exists('openssl_encrypt')) {
            throw new RuntimeException('Required cryptographic extensions are unavailable.');
        }

        $this->validateContext($context);
        $this->validateCredentials($credentials);

        $recipientPublicKey = $this->keys->find($keyId);
        if ($recipientPublicKey === null) {
            throw new RuntimeException('Supervisor credential encryption key is not pinned.');
        }

        $ephemeralKeyPair = sodium_crypto_box_keypair();
        $ephemeralSecret = sodium_crypto_box_secretkey($ephemeralKeyPair);
        $enc = sodium_crypto_box_publickey($ephemeralKeyPair);
        $dh = '';
        $key = '';
        $plaintext = '';
        $eaePrk = $sharedSecret = $secret = $nonce = '';

        try {
            $dh = sodium_crypto_scalarmult($ephemeralSecret, $recipientPublicKey);
            $eaePrk = $this->labeledExtract(self::KEM_SUITE_ID, '', 'eae_prk', $dh);
            $kemContext = $enc . $recipientPublicKey;
            $sharedSecret = $this->labeledExpand(self::KEM_SUITE_ID, $eaePrk, 'shared_secret', $kemContext, 32);

            $pskIdHash = $this->labeledExtract(self::HPKE_SUITE_ID, '', 'psk_id_hash', '');
            $infoHash = $this->labeledExtract(self::HPKE_SUITE_ID, '', 'info_hash', self::HPKE_INFO);
            $scheduleContext = "\x00" . $pskIdHash . $infoHash;
            $secret = $this->labeledExtract(self::HPKE_SUITE_ID, $sharedSecret, 'secret', '');
            $key = $this->labeledExpand(self::HPKE_SUITE_ID, $secret, 'key', $scheduleContext, 32);
            $nonce = $this->labeledExpand(self::HPKE_SUITE_ID, $secret, 'base_nonce', $scheduleContext, 12);

            $aadFields = $context + ['key_id' => $keyId];
            ksort($aadFields, SORT_STRING);
            $aad = json_encode($aadFields, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $plaintext = json_encode($credentials, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            if (strlen($plaintext) > 8192) {
                throw new InvalidArgumentException('Credential payload exceeds the protocol limit.');
            }

            $tag = '';
            $encrypted = openssl_encrypt($plaintext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, $aad, 16);
            if (!is_string($encrypted) || strlen($tag) !== 16) {
                throw new RuntimeException('Credential envelope encryption failed.');
            }

            return [
                'key_id' => $keyId,
                'enc' => $this->base64UrlEncode($enc),
                'ciphertext' => $this->base64UrlEncode($encrypted . $tag),
            ];
        } catch (SodiumException $exception) {
            throw new RuntimeException('Credential envelope key agreement failed.', previous: $exception);
        } catch (Throwable $exception) {
            if ($exception instanceof InvalidArgumentException || $exception instanceof RuntimeException) {
                throw $exception;
            }
            throw new RuntimeException('Credential envelope encryption failed.', previous: $exception);
        } finally {
            sodium_memzero($ephemeralSecret);
            if ($dh !== '') {
                sodium_memzero($dh);
            }
            foreach (['eaePrk', 'sharedSecret', 'secret', 'nonce'] as $temporary) {
                if ($temporary !== '') {
                    sodium_memzero($temporary);
                }
            }
            if ($key !== '') {
                sodium_memzero($key);
            }
            if ($plaintext !== '') {
                sodium_memzero($plaintext);
            }
        }
    }

    private function validateContext(array $context): void
    {
        $required = ['protocol', 'request_id', 'idempotency_key', 'plugin_id', 'generation', 'package_digest', 'credential_version'];
        if (array_diff($required, array_keys($context)) !== [] || array_diff(array_keys($context), $required) !== []
            || $context['protocol'] !== 1
            || !is_string($context['request_id']) || preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/iD', $context['request_id']) !== 1
            || !is_string($context['idempotency_key']) || preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/iD', $context['idempotency_key']) !== 1
            || !is_string($context['plugin_id']) || preg_match('/\A[A-Za-z][A-Za-z0-9_-]{0,63}\z/D', $context['plugin_id']) !== 1
            || !is_int($context['generation']) || $context['generation'] < 0 || $context['generation'] > 9007199254740991
            || !is_string($context['package_digest']) || preg_match('/\A[a-f0-9]{64}\z/D', $context['package_digest']) !== 1
            || !is_int($context['credential_version']) || $context['credential_version'] < 1
            || $context['credential_version'] > 9007199254740991) {
            throw new InvalidArgumentException('Invalid credential envelope context.');
        }
    }

    private function validateCredentials(array $credentials): void
    {
        $allowed = ['driver', 'host', 'port', 'database', 'username', 'password'];
        if ($credentials === [] || array_is_list($credentials)
            || array_diff(array_keys($credentials), $allowed) !== []
            || !in_array($credentials['driver'] ?? null, ['mysql', 'pgsql', 'sqlsrv'], true)
            || !is_string($credentials['host'] ?? null) || $credentials['host'] === '' || strlen($credentials['host']) > 255
            || !is_string($credentials['database'] ?? null) || $credentials['database'] === '' || strlen($credentials['database']) > 128
            || !is_string($credentials['username'] ?? null) || $credentials['username'] === '' || strlen($credentials['username']) > 128
            || !is_string($credentials['password'] ?? null) || strlen($credentials['password']) > 1024
            || (array_key_exists('port', $credentials) && (!is_int($credentials['port']) || $credentials['port'] < 1 || $credentials['port'] > 65535))) {
            throw new InvalidArgumentException('Invalid plugin database credential payload.');
        }
    }

    private function labeledExtract(string $suiteId, string $salt, string $label, string $ikm): string
    {
        if ($salt === '') {
            $salt = str_repeat("\x00", 32);
        }

        return hash_hmac('sha256', 'HPKE-v1' . $suiteId . $label . $ikm, $salt, true);
    }

    private function labeledExpand(string $suiteId, string $prk, string $label, string $info, int $length): string
    {
        if ($length < 0 || $length > 255 * 32 || $length > 65535) {
            throw new InvalidArgumentException('Invalid HPKE output length.');
        }

        $labeledInfo = pack('n', $length) . 'HPKE-v1' . $suiteId . $label . $info;
        $output = '';
        $previous = '';

        for ($counter = 1; strlen($output) < $length; $counter++) {
            $previous = hash_hmac('sha256', $previous . $labeledInfo . chr($counter), $prk, true);
            $output .= $previous;
        }

        return substr($output, 0, $length);
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
