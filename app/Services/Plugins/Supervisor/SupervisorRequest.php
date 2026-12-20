<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Services\Plugins\Supervisor;

use InvalidArgumentException;

final readonly class SupervisorRequest
{
    private const OPERATIONS = [
        'inspect',
        'provision',
        'verify',
        'deliver_database_credential',
        'stop',
        'remove_code',
        'health',
    ];

    private function __construct(
        public string $operation,
        public string $pluginId,
        public int $generation,
        public string $packageDigest,
        public ?string $idempotencyKey,
        public ?int $credentialVersion,
        public ?string $challenge,
        public ?string $manifestDigest,
        public ?string $credentialKeyId,
        public ?string $credentialEnc,
        public ?string $credentialCiphertext,
        public ?string $requestId,
    ) {}

    public static function make(
        string $operation,
        string $pluginId,
        int $generation,
        string $packageDigest,
        ?string $idempotencyKey = null,
        ?int $credentialVersion = null,
        ?string $challenge = null,
        ?string $manifestDigest = null,
        ?string $credentialKeyId = null,
        ?string $credentialEnc = null,
        ?string $credentialCiphertext = null,
        ?string $requestId = null,
    ): self {
        if (!in_array($operation, self::OPERATIONS, true)) {
            throw new InvalidArgumentException('Unsupported supervisor operation.');
        }

        if (preg_match('/\A[A-Za-z][A-Za-z0-9_-]{0,63}\z/D', $pluginId) !== 1) {
            throw new InvalidArgumentException('Invalid plugin identifier.');
        }

        if ($generation < 0 || preg_match('/\A[a-f0-9]{64}\z/D', $packageDigest) !== 1) {
            throw new InvalidArgumentException('Invalid deployment generation or package digest.');
        }

        $stateChanging = in_array($operation, [
            'provision', 'verify', 'deliver_database_credential', 'stop', 'remove_code',
        ], true);

        if ($stateChanging && ($idempotencyKey === null || !self::isUuidV4($idempotencyKey))) {
            throw new InvalidArgumentException('A UUIDv4 idempotency key is required.');
        }

        if ($requestId !== null && !self::isUuidV4($requestId)) {
            throw new InvalidArgumentException('Invalid request ID.');
        }

        if ($idempotencyKey !== null && !self::isUuidV4($idempotencyKey)) {
            throw new InvalidArgumentException('Invalid idempotency key.');
        }

        if (in_array($operation, ['verify', 'deliver_database_credential'], true)
            && ($credentialVersion === null || $credentialVersion < 1)) {
            throw new InvalidArgumentException('A positive credential version is required.');
        }

        if ($operation === 'verify') {
            $decodedChallenge = $challenge === null
                ? false
                : base64_decode(strtr($challenge, '-_', '+/'), true);

            if ($decodedChallenge === false || strlen($decodedChallenge) !== 32
                || rtrim(strtr(base64_encode($decodedChallenge), '+/', '-_'), '=') !== $challenge) {
                throw new InvalidArgumentException('A canonical 32-byte base64url challenge is required.');
            }
        }

        if ($operation === 'provision'
            && ($manifestDigest === null || preg_match('/\A[a-f0-9]{64}\z/D', $manifestDigest) !== 1)) {
            throw new InvalidArgumentException('A valid manifest digest is required.');
        }

        if ($operation === 'deliver_database_credential') {
            if (!is_string($credentialKeyId) || preg_match('/\\A[A-Za-z0-9_-]{1,64}\\z/D', $credentialKeyId) !== 1
                || !is_string($credentialEnc) || !self::isCanonicalBase64Url($credentialEnc, 32)
                || !is_string($credentialCiphertext) || !self::isCanonicalBase64Url($credentialCiphertext, null)
                || strlen(base64_decode(strtr($credentialCiphertext . str_repeat('=', (4 - strlen($credentialCiphertext) % 4) % 4), '-_', '+/'), true) ?: '') < 17) {
                throw new InvalidArgumentException('A valid encrypted credential envelope is required.');
            }
        } elseif ($credentialKeyId !== null || $credentialEnc !== null || $credentialCiphertext !== null) {
            throw new InvalidArgumentException('Credential envelope is not valid for this operation.');
        }

        if (!in_array($operation, ['verify', 'deliver_database_credential'], true) && ($challenge !== null || $credentialVersion !== null)) {
            throw new InvalidArgumentException('Challenge is not valid for this operation.');
        }

        if ($operation !== 'provision' && $manifestDigest !== null) {
            throw new InvalidArgumentException('Manifest digest is not valid for this operation.');
        }

        return new self(
            $operation,
            $pluginId,
            $generation,
            $packageDigest,
            $idempotencyKey,
            $credentialVersion,
            $challenge,
            $manifestDigest,
            $credentialKeyId,
            $credentialEnc,
            $credentialCiphertext,
            $requestId,
        );
    }

    private static function isCanonicalBase64Url(string $value, ?int $expectedBytes): bool
    {
        if ($value === '' || preg_match('/\\A[A-Za-z0-9_-]+\\z/D', $value) !== 1) {
            return false;
        }

        $decoded = base64_decode(strtr($value . str_repeat('=', (4 - strlen($value) % 4) % 4), '-_', '+/'), true);
        return $decoded !== false
            && ($expectedBytes === null || strlen($decoded) === $expectedBytes)
            && rtrim(strtr(base64_encode($decoded), '+/', '-_'), '=') === $value;
    }

    private static function isUuidV4(string $value): bool
    {
        return preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/iD', $value) === 1;
    }
}
