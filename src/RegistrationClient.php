<?php
/**
 * SPDX-FileCopyrightText: 2027 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
declare(strict_types=1);

namespace Yvsou\PluginSdk;

use RuntimeException;
use Yvsou\PluginSdk\Protocol;

/**
 * Durable Ed25519 identity and signed Core registration transport.
 * The Core verification key is pinned out-of-band; a key supplied by Core
 * inside an untrusted response is never trusted on its own.
 */
class RegistrationClient
{
    private string $baseUrl;
    private string $statePath;
    private string $corePublicKey;
    private array $state;

    public function __construct(?string $baseUrl = null, ?string $statePath = null, ?string $corePublicKey = null)
    {
        $this->baseUrl = rtrim($baseUrl ?? (string) getenv('CORE_API_BASE_URL'), '/');
        $parts = parse_url($this->baseUrl);
        if (!$parts || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            throw new RuntimeException('CORE_API_BASE_URL must be an HTTPS origin.');
        }
        $this->statePath = $statePath ?? (string) (getenv('PLUGIN_IDENTITY_FILE') ?: getcwd() . '/storage/plugin-identity.json');
        $pinned = $corePublicKey ?? (string) getenv('PLUGIN_CORE_PUBLIC_KEY');
        $decoded = self::decode($pinned);
        if ($decoded === null || strlen($decoded) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            throw new RuntimeException('PLUGIN_CORE_PUBLIC_KEY must contain the pinned Core Ed25519 public key.');
        }
        $this->corePublicKey = $decoded;
        $this->state = $this->loadOrCreateIdentity();
    }

    /** @param array<string,mixed> $details */
    public function register(array $details): array
    {
        if (!empty($this->state['registration_id'])) {
            return $this->poll();
        }
        $normalized = [
            'display_name' => trim(strip_tags((string) ($details['display_name'] ?? ''))),
            'description' => trim(strip_tags((string) ($details['description'] ?? ''))),
            'version' => trim(strip_tags((string) ($details['version'] ?? ''))),
            'operator' => trim(strip_tags((string) ($details['operator'] ?? ''))),
            'deployment_type' => (string) ($details['deployment_type'] ?? 'remote'),
            'requested_scopes' => array_values(array_unique(array_map('strval', $details['requested_scopes'] ?? []))),
        ];
        if ($normalized['display_name'] === '' || !in_array($normalized['deployment_type'], ['local', 'remote'], true)) {
            throw new RuntimeException('Invalid plugin registration details.');
        }
        foreach ($normalized['requested_scopes'] as $scope) {
            if (!preg_match('/\A[a-z][a-z0-9._-]{0,95}\z/D', $scope)) {
                throw new RuntimeException('Invalid requested scope.');
            }
        }
        $nonce = self::nonce();
        $timestamp = time();
        $public = self::encode($this->state['public_key']);
        $transcript = Protocol::registrationTranscript($normalized, $public, $nonce, $timestamp);
        $signature = Protocol::sign($transcript, $this->state['secret_key']);
        $payload = $normalized + [
            'public_key' => $public,
            'nonce' => $nonce,
            'timestamp' => $timestamp,
            'signature' => $signature,
        ];
        $response = $this->send('POST', '/api/v1/plugins/registrations', self::canonical($payload));
        $this->acceptReceipt($response);
        $this->state['registration_id'] = (string) ($response['registration']['registration_id'] ?? '');
        if ($this->state['registration_id'] === '') {
            throw new RuntimeException('Core returned no registration ID.');
        }
        $this->state['status'] = (string) ($response['registration']['status'] ?? 'pending');
        $this->state['approved_scopes'] = $response['registration']['approved_scopes'] ?? [];
        $this->save();
        return $response['registration'];
    }

    /** Poll from a cron/scheduler; pending registrations may remain pending indefinitely. */
    public function poll(): array
    {
        $id = (string) ($this->state['registration_id'] ?? '');
        if ($id === '') {
            throw new RuntimeException('Plugin has not submitted its initial registration.');
        }
        $nonce = self::nonce();
        $timestamp = time();
        $keyId = $this->keyId();
        $transcript = Protocol::pollTranscript($id, $keyId, $nonce, $timestamp);
        $signature = Protocol::sign($transcript, $this->state['secret_key']);
        $query = http_build_query([
            'key_id' => $keyId, 'nonce' => $nonce, 'timestamp' => $timestamp, 'signature' => $signature,
        ], '', '&', PHP_QUERY_RFC3986);
        $response = $this->send('GET', '/api/v1/plugins/registrations/' . rawurlencode($id) . '/status?' . $query, '');
        $this->acceptReceipt($response);
        $registration = $response['registration'];
        if (($registration['registration_id'] ?? null) !== $id
            || ($registration['plugin_key_id'] ?? null) !== $keyId) {
            throw new RuntimeException('Core approval receipt is bound to a different plugin identity.');
        }
        $this->state['status'] = (string) ($registration['status'] ?? 'pending');
        $this->state['approved_scopes'] = $registration['approved_scopes'] ?? [];
        $this->state['last_poll_at'] = time();
        $this->save();
        return $registration;
    }

    /** Obtain a short-lived Core bearer only after the identity has been enabled. */
    public function issueCredential(): array
    {
        if (($this->state['status'] ?? '') !== 'enabled') {
            throw new RuntimeException('Core API access is not enabled for this registration.');
        }
        return $this->signedRequest('POST', '/api/v1/plugins/credentials', '', null);
    }

    /** Send a signed, registration-bound Core API request. */
    public function signedRequest(string $method, string $pathAndQuery, string $body = '', ?string $bearer = null): array
    {
        if (empty($this->state['registration_id'])) {
            throw new RuntimeException('Plugin registration is not initialized.');
        }
        if ($pathAndQuery === '' || $pathAndQuery[0] !== '/' || str_contains($pathAndQuery, '#')
            || str_contains($pathAndQuery, "\r") || str_contains($pathAndQuery, "\n")) {
            throw new RuntimeException('Invalid Core request target.');
        }
        $timestamp = time();
        $nonce = self::nonce();
        $keyId = $this->keyId();
        $message = Protocol::requestTranscript(
            $method,
            $pathAndQuery,
            $body,
            $this->state['registration_id'],
            $keyId,
            $timestamp,
            $nonce,
            $this->baseUrl,
        );
        $headers = [
            'X-Plugin-Registration-Id: ' . $this->state['registration_id'],
            'X-Plugin-Key-Id: ' . $keyId,
            'X-Plugin-Timestamp: ' . $timestamp,
            'X-Plugin-Nonce: ' . $nonce,
            'X-Plugin-Signature: ' . Protocol::sign($message, $this->state['secret_key']),
        ];
        if ($bearer !== null && $bearer !== '') {
            $headers[] = 'Authorization: Bearer ' . $bearer;
        }
        return $this->send($method, $pathAndQuery, $body, $headers);
    }

    public function keyId(): string
    {
        return Protocol::keyId($this->state['public_key']);
    }

    private function acceptReceipt(array $response): void
    {
        $registration = $response['registration'] ?? null;
        $signature = self::decode((string) ($response['signature'] ?? ''));
        $returnedKey = self::decode((string) ($response['core_public_key'] ?? ''));
        if (!is_array($registration) || $signature === null || $returnedKey === null
            || !hash_equals($this->corePublicKey, $returnedKey)
            || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES
            || !Protocol::verify(Protocol::canonicalJson($registration), self::encode($signature), $this->corePublicKey)) {
            throw new RuntimeException('Core registration receipt signature or pinned key is invalid.');
        }
        $expectedKeyId = substr(hash('sha256', $this->corePublicKey), 0, 32);
        if (($registration['core_key_id'] ?? null) !== $expectedKeyId) {
            throw new RuntimeException('Core registration receipt key ID is invalid.');
        }
    }

    private function send(string $method, string $target, string $body, array $headers = []): array
    {
        $headers = array_merge(['Accept: application/json'], $headers);
        if ($body !== '') {
            $headers[] = 'Content-Type: application/json';
        }
        $context = stream_context_create([
            'http' => [
                'method' => strtoupper($method),
                'header' => implode("\r\n", $headers) . "\r\n",
                'content' => $body,
                'timeout' => 10,
                'ignore_errors' => true,
                'follow_location' => 0,
                'max_redirects' => 0,
                'protocol_version' => 1.1,
            ],
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
                'allow_self_signed' => false,
                'SNI_enabled' => true,
                'disable_compression' => true,
            ],
        ]);
        $responseBody = @file_get_contents($this->baseUrl . $target, false, $context);
        $statusLine = $http_response_header[0] ?? '';
        if (!is_string($responseBody) || strlen($responseBody) > 1048576
            || !preg_match('/\s([1-5][0-9]{2})\s/', $statusLine, $match)) {
            throw new RuntimeException('Core request failed without a valid HTTP response.');
        }
        try {
            $decoded = json_decode($responseBody, true, 32, JSON_THROW_ON_ERROR);
        } catch (\Throwable $error) {
            throw new RuntimeException('Core returned invalid JSON.', 0, $error);
        }
        if ((int) $match[1] < 200 || (int) $match[1] >= 300 || !is_array($decoded) || ($decoded['success'] ?? false) !== true) {
            throw new RuntimeException('Core rejected the plugin request with HTTP ' . $match[1] . '.');
        }
        return $decoded;
    }

    private function loadOrCreateIdentity(): array
    {
        $directory = dirname($this->statePath);
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Cannot create plugin identity directory.');
        }
        if (is_file($this->statePath)) {
            $raw = file_get_contents($this->statePath);
            $state = is_string($raw) ? json_decode($raw, true) : null;
            if (!is_array($state) || !isset($state['public_key'], $state['secret_key'])) {
                throw new RuntimeException('Plugin identity state is corrupt; refusing to replace it.');
            }
            $public = self::decode((string) $state['public_key']);
            $secret = self::decode((string) $state['secret_key']);
            if ($public === null || $secret === null || strlen($public) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES
                || strlen($secret) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES
                || !hash_equals($public, sodium_crypto_sign_publickey_from_secretkey($secret))) {
                throw new RuntimeException('Plugin identity keypair is invalid.');
            }
            $state['public_key'] = $public;
            $state['secret_key'] = $secret;
            return $state;
        }
        $pair = sodium_crypto_sign_keypair();
        $state = [
            'public_key' => sodium_crypto_sign_publickey($pair),
            'secret_key' => sodium_crypto_sign_secretkey($pair),
            'registration_id' => null,
            'status' => 'unregistered',
            'approved_scopes' => [],
        ];
        $this->state = $state;
        $this->save();
        return $state;
    }

    private function save(): void
    {
        $stored = $this->state;
        $stored['public_key'] = self::encode($this->state['public_key']);
        $stored['secret_key'] = self::encode($this->state['secret_key']);
        $path = $this->statePath;
        $temp = $path . '.tmp.' . bin2hex(random_bytes(6));
        $json = self::canonical($stored);
        $handle = fopen($temp, 'xb');
        if ($handle === false) {
            throw new RuntimeException('Cannot create plugin identity state.');
        }
        try {
            if (!chmod($temp, 0600) || fwrite($handle, $json) !== strlen($json) || !fflush($handle)) {
                throw new RuntimeException('Cannot persist plugin identity state.');
            }
            if (function_exists('fsync')) {
                fsync($handle);
            }
        } finally {
            fclose($handle);
        }
        if (!rename($temp, $path)) {
            @unlink($temp);
            throw new RuntimeException('Cannot atomically replace plugin identity state.');
        }
        @chmod($path, 0600);
    }

    private static function canonical(array $value): string
    {
        return Protocol::canonicalJson($value);
    }

    private static function nonce(): string
    {
        return self::encode(random_bytes(24));
    }

    private static function encode(string $value): string
    {
        return Protocol::encode($value);
    }

    private static function decode(string $value): ?string
    {
        if ($value === '' || !preg_match('/\A[A-Za-z0-9_-]+\z/D', $value)) {
            return null;
        }
        try {
            return Protocol::decode($value);
        } catch (\Throwable) {
            return null;
        }
    }
}
