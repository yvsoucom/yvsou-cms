<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Services\Plugins\Supervisor;

use Throwable;

/**
 * Authenticated Core-to-supervisor transport. Credential requests may contain
 * only an HPKE envelope; this client never accepts or serializes plaintext secrets.
 */
final class UnixSocketPluginSupervisorClient implements PluginSupervisorClient
{
    private const MAX_FRAME = 65536;
    private const PROTOCOL_VERSION = 1;

    public function __construct(
        private readonly SupervisorResponseSignatureVerifier $verifier,
    ) {}

    public function send(SupervisorRequest $request): SupervisorResult
    {
        // Enforce the opt-in switch here as well as in the service-container
        // binding. Direct construction in a test, command, or future service
        // must never bypass the administrator's disabled-by-default setting.
        if (config('plugin_supervisor.transport_enabled') !== true) {
            return SupervisorResult::unavailable();
        }

        $path = config('plugin_supervisor.socket_path');
        $ownerUid = config('plugin_supervisor.socket_owner_uid');
        $groupGid = config('plugin_supervisor.socket_group_gid');

        if (!is_string($path) || $path === '' || !str_starts_with($path, DIRECTORY_SEPARATOR)
            || !is_int($ownerUid) || $ownerUid < 0
            || !is_int($groupGid) || $groupGid < 0
            || !$this->isTrustedSocket($path, $ownerUid, $groupGid)) {
            return SupervisorResult::unavailable();
        }

        $requestId = $request->requestId ?? self::uuidV4();
        $payload = [
            'protocol' => self::PROTOCOL_VERSION,
            'request_id' => $requestId,
            'operation' => $request->operation,
            'plugin_id' => $request->pluginId,
            'generation' => $request->generation,
            'package_digest' => $request->packageDigest,
        ];

        if ($request->idempotencyKey !== null) {
            $payload['idempotency_key'] = $request->idempotencyKey;
        }
        if ($request->manifestDigest !== null) {
            $payload['manifest_digest'] = $request->manifestDigest;
        }
        if ($request->credentialVersion !== null) {
            $payload['credential_version'] = $request->credentialVersion;
        }
        if ($request->challenge !== null) {
            $payload['challenge'] = $request->challenge;
        }
        if ($request->credentialKeyId !== null) {
            $payload['credential_key_id'] = $request->credentialKeyId;
            $payload['credential_enc'] = $request->credentialEnc;
            $payload['credential_ciphertext'] = $request->credentialCiphertext;
        }

        try {
            $encodedRequest = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return SupervisorResult::protocolError();
        }

        if ($encodedRequest === '' || strlen($encodedRequest) > self::MAX_FRAME) {
            return SupervisorResult::protocolError();
        }

        $stream = @stream_socket_client(
            'unix://' . $path,
            $errorCode,
            $errorMessage,
            1.0,
            STREAM_CLIENT_CONNECT,
        );
        if (!is_resource($stream)) {
            return SupervisorResult::unavailable();
        }

        try {
            stream_set_timeout($stream, 2);
            $frame = pack('N', strlen($encodedRequest)) . $encodedRequest;
            if (!$this->writeAll($stream, $frame)) {
                return SupervisorResult::unavailable();
            }

            $header = $this->readExact($stream, 4);
            if ($header === null) {
                return SupervisorResult::unavailable();
            }

            $length = unpack('Nlength', $header)['length'] ?? 0;
            if (!is_int($length) || $length < 2 || $length > self::MAX_FRAME) {
                return SupervisorResult::protocolError();
            }

            $responseFrame = $this->readExact($stream, $length);
            if ($responseFrame === null || !feof($stream) && fread($stream, 1) !== '') {
                return SupervisorResult::protocolError();
            }

            $expected = [
                'protocol' => self::PROTOCOL_VERSION,
                'request_id' => $requestId,
                'plugin_id' => $request->pluginId,
                'generation' => $request->generation,
                'package_digest' => $request->packageDigest,
            ];
            if ($request->credentialVersion !== null) {
                $expected['credential_version'] = $request->credentialVersion;
            }

            $verified = $this->verifier->verifyResponseFrame($responseFrame, $expected);
            if ($verified === null) {
                return SupervisorResult::protocolError();
            }

            return SupervisorResult::fromVerifiedStatus($verified['status']);
        } catch (Throwable) {
            // Never surface raw transport exceptions: stream errors can contain
            // socket paths or buffered protocol bytes.
            return SupervisorResult::protocolError();
        } finally {
            fclose($stream);
        }
    }

    private function isTrustedSocket(string $path, int $ownerUid, int $groupGid): bool
    {
        $applicationRoot = realpath(base_path());
        if ($applicationRoot === false || str_starts_with($path, rtrim($applicationRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)) {
            return false;
        }

        if ($path !== rtrim($path, DIRECTORY_SEPARATOR) || str_contains($path, DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR)) {
            return false;
        }

        $cursor = DIRECTORY_SEPARATOR;
        $parts = array_values(array_filter(explode(DIRECTORY_SEPARATOR, trim($path, DIRECTORY_SEPARATOR)), 'strlen'));
        foreach ($parts as $index => $part) {
            $cursor = rtrim($cursor, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $part;
            $stat = @lstat($cursor);
            if (!is_array($stat) || (($stat['mode'] & 0120000) === 0120000)) {
                return false;
            }
            if ($index < count($parts) - 1
                && ((($stat['mode'] & 0170000) !== 0040000)
                    || (int) $stat['uid'] !== 0
                    || (($stat['mode'] & 0022) !== 0))) {
                return false;
            }
        }

        $realParent = realpath(dirname($path));
        if ($realParent === false || $realParent !== dirname($path)) {
            return false;
        }

        $stat = @lstat($path);
        return is_array($stat)
            && (($stat['mode'] & 0170000) === 0140000)
            && (int) $stat['uid'] === $ownerUid
            && (int) $stat['gid'] === $groupGid
            && (($stat['mode'] & 0777) === 0660);
    }

    /** @param resource $stream */
    private function writeAll($stream, string $bytes): bool
    {
        $offset = 0;
        $length = strlen($bytes);
        while ($offset < $length) {
            $written = @fwrite($stream, substr($bytes, $offset));
            if (!is_int($written) || $written < 1) {
                return false;
            }
            $offset += $written;
        }

        return true;
    }

    /** @param resource $stream */
    private function readExact($stream, int $length): ?string
    {
        $buffer = '';
        while (strlen($buffer) < $length) {
            $chunk = @fread($stream, $length - strlen($buffer));
            if (!is_string($chunk) || $chunk === '') {
                return null;
            }
            $buffer .= $chunk;
        }

        return $buffer;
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
