<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Services\Plugins\Supervisor;

use JsonException;
use RuntimeException;
use SodiumException;

/**
 * RFC 9180 base-mode HPKE envelope for the supervisor's X25519 recipient key.
 *
 * This class only creates ciphertext. It does not deliver credentials, store
 * secrets, or authorize plugin activation.
 */
final class SupervisorCredentialEnvelope
{
    private const INFO = 'YVSOU-CMS plugin credential delivery v1';

    /**
     * @param array<string, mixed> $credential
     * @param array{protocol:int,request_id:string,idempotency_key:string,plugin_id:string,generation:int,package_digest:string,credential_version:int} $context
     * @return array{key_id:string,enc:string,ciphertext:string}
     */
    public function seal(array $credential, string $keyId, string $publicKey, array $context): array
    {
        if (!extension_loaded('sodium') || !function_exists('openssl_encrypt')) {
            throw new RuntimeException('Required credential encryption primitives are unavailable.');
        }

        if (preg_match('/\A[A-Za-z0-9_-]{1,64}\z/D', $keyId) !== 1
            || strlen($publicKey) !== SODIUM_CRYPTO_BOX_PUBLICKEYBYTES
            || !self::isSupportedCredentialPayload($credential, is_string($context['plugin_id'] ?? null) ? $context['plugin_id'] : '')
            || ($context['protocol'] ?? null) !== 1
            || !is_string($context['request_id'] ?? null)
            || !self::isUuidV4($context['request_id'])
            || !is_string($context['idempotency_key'] ?? null)
            || !self::isUuidV4($context['idempotency_key'])
            || !is_string($context['plugin_id'] ?? null)
            || preg_match('/\A[A-Za-z][A-Za-z0-9_-]{0,63}\z/D', $context['plugin_id']) !== 1
            || !is_int($context['generation'] ?? null)
            || $context['generation'] < 0
            || $context['generation'] > 9007199254740991
            || !is_string($context['package_digest'] ?? null)
            || preg_match('/\A[a-f0-9]{64}\z/D', $context['package_digest']) !== 1
            || !is_int($context['credential_version'] ?? null)
            || $context['credential_version'] < 1
            || $context['credential_version'] > 9007199254740991) {
            throw new RuntimeException('Invalid credential envelope context.');
        }

        $ephemeralSecret = random_bytes(SODIUM_CRYPTO_BOX_SECRETKEYBYTES);

        try {
            $enc = sodium_crypto_scalarmult_base($ephemeralSecret);
            $sharedDH = sodium_crypto_scalarmult($ephemeralSecret, $publicKey);
            $kemSuite = "KEM\x00\x20";
            $eaePrk = self::labeledExtract($kemSuite, '', 'eae_prk', $sharedDH);
            $kemContext = $enc . $publicKey;
            $sharedSecret = self::labeledExpand($kemSuite, $eaePrk, 'shared_secret', $kemContext, 32);

            $suite = "HPKE\x00\x20\x00\x01\x00\x02";
            $pskIdHash = self::labeledExtract($suite, '', 'psk_id_hash', '');
            $infoHash = self::labeledExtract($suite, '', 'info_hash', self::INFO);
            $scheduleContext = "\x00" . $pskIdHash . $infoHash;
            $secret = self::labeledExtract($suite, $sharedSecret, 'secret', '');
            $key = self::labeledExpand($suite, $secret, 'key', $scheduleContext, 32);
            $nonce = self::labeledExpand($suite, $secret, 'base_nonce', $scheduleContext, 12);

            $aadContext = [
                'credential_version' => $context['credential_version'],
                'generation' => $context['generation'],
                'idempotency_key' => $context['idempotency_key'],
                'key_id' => $keyId,
                'package_digest' => $context['package_digest'],
                'plugin_id' => $context['plugin_id'],
                'protocol' => $context['protocol'],
                'request_id' => $context['request_id'],
            ];
            $aad = json_encode($aadContext, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $plaintext = json_encode($credential, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            if (strlen($plaintext) > 8192) {
                throw new RuntimeException('Credential payload exceeds the protocol limit.');
            }
            $tag = '';
            $encrypted = openssl_encrypt($plaintext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, $aad, 16);
            if (!is_string($encrypted) || strlen($tag) !== 16) {
                throw new RuntimeException('Credential envelope encryption failed.');
            }

            return [
                'key_id' => $keyId,
                'enc' => self::base64UrlEncode($enc),
                'ciphertext' => self::base64UrlEncode($encrypted . $tag),
            ];
        } catch (JsonException|SodiumException $exception) {
            throw new RuntimeException('Credential envelope creation failed.', 0, $exception);
        } finally {
            sodium_memzero($ephemeralSecret);
            if (isset($eaePrk)) {
                sodium_memzero($eaePrk);
            }
            if (isset($nonce)) {
                sodium_memzero($nonce);
            }
            if (isset($sharedDH)) {
                sodium_memzero($sharedDH);
            }
            if (isset($sharedSecret)) {
                sodium_memzero($sharedSecret);
            }
            if (isset($secret)) {
                sodium_memzero($secret);
            }
            if (isset($key)) {
                sodium_memzero($key);
            }
            if (isset($plaintext)) {
                sodium_memzero($plaintext);
            }
        }
    }

    /**
     * Accept only the exact connection shapes emitted by PluginDatabaseManager.
     * The envelope cannot become a generic secret or runtime-configuration tunnel.
     *
     * @param array<string, mixed> $credential
     */
    private static function isSupportedCredentialPayload(array $credential, string $pluginId): bool
    {
        if (array_is_list($credential)) {
            return false;
        }

        if (($credential['driver'] ?? null) === 'sqlite') {
            $keys = ['busy_timeout', 'database', 'driver', 'foreign_key_constraints', 'journal_mode', 'prefix', 'synchronous'];
            sort($keys, SORT_STRING);
            $actual = array_keys($credential);
            sort($actual, SORT_STRING);

            return $actual === $keys
                && is_string($credential['database'])
                && str_starts_with($credential['database'], DIRECTORY_SEPARATOR)
                && $credential['database'] === rtrim($credential['database'], DIRECTORY_SEPARATOR)
                && !str_contains($credential['database'], DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR)
                && !str_contains($credential['database'], "\0")
                && str_ends_with($credential['database'], DIRECTORY_SEPARATOR . $pluginId . DIRECTORY_SEPARATOR . 'database.sqlite')
                && $credential['prefix'] === ''
                && $credential['foreign_key_constraints'] === true
                && $credential['busy_timeout'] === 5000
                && $credential['journal_mode'] === 'WAL'
                && $credential['synchronous'] === 'NORMAL';
        }

        if (($credential['driver'] ?? null) === 'mysql') {
            $keys = ['charset', 'collation', 'database', 'driver', 'engine', 'host', 'options', 'password', 'port', 'prefix', 'prefix_indexes', 'strict', 'unix_socket', 'username'];
            sort($keys, SORT_STRING);
            $actual = array_keys($credential);
            sort($actual, SORT_STRING);

            return $actual === $keys
                && is_string($credential['host'])
                && $credential['host'] !== ''
                && strlen($credential['host']) <= 255
                && is_int($credential['port'])
                && $credential['port'] >= 1 && $credential['port'] <= 65535
                && is_string($credential['database'])
                && preg_match('/\A[A-Za-z0-9_]{1,64}\z/D', $credential['database']) === 1
                && is_string($credential['username'])
                && preg_match('/\A[A-Za-z0-9_.@%-]{1,128}\z/D', $credential['username']) === 1
                && is_string($credential['password'])
                && $credential['password'] !== ''
                && strlen($credential['password']) <= 4096
                && $credential['unix_socket'] === ''
                && $credential['charset'] === 'utf8mb4'
                && $credential['collation'] === 'utf8mb4_unicode_ci'
                && $credential['prefix'] === ''
                && $credential['prefix_indexes'] === true
                && $credential['strict'] === true
                && $credential['engine'] === null
                && $credential['options'] === [];
        }

        return false;
    }

    private static function labeledExtract(string $suite, string $salt, string $label, string $ikm): string
    {
        $actualSalt = $salt === '' ? str_repeat("\x00", 32) : $salt;

        return hash_hmac('sha256', 'HPKE-v1' . $suite . $label . $ikm, $actualSalt, true);
    }

    private static function labeledExpand(string $suite, string $prk, string $label, string $info, int $length): string
    {
        if ($length < 0 || $length > 255 * 32 || $length > 65535) {
            throw new RuntimeException('Invalid HPKE output length.');
        }

        $labeledInfo = pack('n', $length) . 'HPKE-v1' . $suite . $label . $info;
        $output = '';
        $previous = '';
        $blocks = (int) ceil($length / 32);

        for ($i = 1; $i <= $blocks; $i++) {
            $previous = hash_hmac('sha256', $previous . $labeledInfo . chr($i), $prk, true);
            $output .= $previous;
        }

        return substr($output, 0, $length);
    }

    private static function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private static function isUuidV4(string $value): bool
    {
        return preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/iD', $value) === 1;
    }
}
