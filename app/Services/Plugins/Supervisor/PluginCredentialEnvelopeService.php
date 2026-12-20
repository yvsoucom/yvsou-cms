<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Services\Plugins\Supervisor;

use RuntimeException;

/**
 * Resolves the administrator-pinned recipient key before creating a credential
 * envelope. Callers cannot supply or introduce an arbitrary recipient key.
 */
final class PluginCredentialEnvelopeService
{
    public function __construct(
        private readonly SupervisorCredentialKeyStore $keys,
        private readonly SupervisorCredentialEnvelope $envelopes,
    ) {}

    /**
     * @return array{key_id:string,enc:string,ciphertext:string}
     */
    public function seal(array $credentials, string $keyId, array $context): array
    {
        $publicKey = $this->keys->find($keyId);
        if ($publicKey === null) {
            throw new RuntimeException('Supervisor credential encryption key is not pinned.');
        }

        return $this->envelopes->seal($credentials, $keyId, $publicKey, $context);
    }
}
