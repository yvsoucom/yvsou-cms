<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later OR LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace App\Services\Plugins\Supervisor;

final readonly class SupervisorResult
{
    private function __construct(
        public SupervisorOutcome $outcome,
        public ?string $errorCode = null,
    ) {}

    public static function unavailable(): self
    {
        return new self(SupervisorOutcome::UNAVAILABLE, 'supervisor_unavailable');
    }

    public static function rejected(string $errorCode): self
    {
        return new self(SupervisorOutcome::REJECTED, $errorCode);
    }

    public static function protocolError(): self
    {
        return new self(SupervisorOutcome::PROTOCOL_ERROR, 'invalid_supervisor_protocol');
    }

    public function succeeded(): bool
    {
        return $this->outcome === SupervisorOutcome::SUCCESS;
    }

    public function isRoutable(): bool
    {
        return false;
    }
}
