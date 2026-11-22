<?php

namespace App\Modules\Auth\Infrastructure\Services;

use App\Modules\Auth\Domain\Services\LoginRateLimiterInterface;
use Illuminate\Cache\RateLimiter;

class CacheLoginRateLimiter implements LoginRateLimiterInterface
{
    public function __construct(
        private readonly RateLimiter $rateLimiter,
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
        return max(1, (int) config('auth.login_lockout.max_attempts', 5));
    }

    private function decaySeconds(): int
    {
        return max(1, (int) config('auth.login_lockout.decay_minutes', 15)) * 60;
    }
}
