<?php

namespace App\Modules\Auth\Domain\Services;

interface LoginRateLimiterInterface
{
    public function isLocked(string $key): bool;

    public function secondsRemaining(string $key): int;

    /**
     * Record a failed login attempt and return the remaining attempts before lockout.
     */
    public function recordFailedAttempt(string $key): int;

    public function clear(string $key): void;

    public function maxAttempts(): int;
}
