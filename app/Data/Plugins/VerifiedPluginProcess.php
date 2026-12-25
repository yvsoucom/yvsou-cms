<?php
/** SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary */
declare(strict_types=1);

namespace App\Data\Plugins;

use InvalidArgumentException;

/**
 * Process identity attested by a trusted Core deployment backend.
 *
 * Never construct this value from plugin HTTP request data. Local and remote
 * adapters are responsible for proving the process generation independently.
 */
final readonly class VerifiedPluginProcess
{
    /**
     * @param list<string> $scopes
     */
    public function __construct(
        public string $instanceId,
        public string $plugin,
        public string $processGeneration,
        public string $deploymentType,
        public array $scopes = [],
    ) {
        if (!preg_match('/\A[A-Za-z0-9][A-Za-z0-9._:-]{0,127}\z/D', $instanceId)
            || !preg_match('/\A[a-z][a-z0-9_-]{1,63}\z/D', $plugin)
            || !preg_match('/\A[A-Za-z0-9][A-Za-z0-9._:-]{0,127}\z/D', $processGeneration)
            || !in_array($deploymentType, ['local', 'remote'], true)) {
            throw new InvalidArgumentException('Invalid verified plugin process identity.');
        }

        foreach ($scopes as $scope) {
            if (!is_string($scope) || !preg_match('/\A[a-z][a-z0-9.*_-]{0,95}\z/D', $scope)) {
                throw new InvalidArgumentException('Invalid verified plugin scope.');
            }
        }
    }
}
