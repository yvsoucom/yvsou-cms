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
        public ?string $status = null,
    ) {}

    public static function success(): self
    {
        return new self(SupervisorOutcome::SUCCESS, null, 'ok');
    }

    public static function fromVerifiedStatus(string $status): self
    {
        return match ($status) {
            'ok' => self::success(),
            'unavailable' => self::unavailable(),
            'rejected', 'not_found', 'conflict', 'stale_generation',
            'challenge_invalid', 'challenge_expired', 'internal_error' => self::rejected($status),
            default => self::protocolError(),
        };
    }

    public static function unavailable(): self
    {
        return new self(SupervisorOutcome::UNAVAILABLE, 'supervisor_unavailable', 'unavailable');
    }

    public static function rejected(string $errorCode): self
    {
        return new self(SupervisorOutcome::REJECTED, $errorCode, $errorCode);
    }

    public static function protocolError(): self
    {
        return new self(SupervisorOutcome::PROTOCOL_ERROR, 'invalid_supervisor_protocol', null);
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
