<?php

namespace App\Modules\Auth\Infrastructure\Services;

use App\Modules\Auth\Domain\Services\LoginRateLimiterInterface;
use App\Shared\Settings\Contracts\SecuritySettingsProviderInterface;
use Illuminate\Cache\RateLimiter;

class CacheLoginRateLimiter implements LoginRateLimiterInterface
{
    public function __construct(
        private readonly RateLimiter $rateLimiter,
        private readonly ?SecuritySettingsProviderInterface $securitySettings = null,
    ) {}

    public function isLocked(string $key): bool
    {
        return $this->rateLimiter->tooManyAttempts($key, $this->maxAttempts());
    }

    public function secondsRemaining(string $key): int
    {
        return max(1, $this->rateLimiter->availableIn($key));
    }

    public function recordFailedAttempt(string $key): int
    {
        $this->rateLimiter->hit($key, $this->decaySeconds());

        return max(0, $this->rateLimiter->remaining($key, $this->maxAttempts()));
    }

    public function clear(string $key): void
    {
        $this->rateLimiter->clear($key);
    }

    public function maxAttempts(): int
    {
        $configured = $this->securitySettings?->loginMaxAttempts()
            ?? (int) config('auth.login_lockout.max_attempts', 5);

        return max(1, $configured);
    }

    private function decaySeconds(): int
    {
        $minutes = $this->securitySettings?->loginLockoutMinutes()
            ?? (int) config('auth.login_lockout.decay_minutes', 15);

        return max(1, $minutes) * 60;
    }
}
