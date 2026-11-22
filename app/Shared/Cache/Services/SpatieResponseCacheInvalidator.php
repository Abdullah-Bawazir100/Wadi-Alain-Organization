<?php

namespace App\Shared\Cache\Services;

use App\Shared\Cache\Contracts\ResponseCacheInvalidatorInterface;
use Spatie\ResponseCache\ResponseCache;

class SpatieResponseCacheInvalidator implements ResponseCacheInvalidatorInterface
{
    public function __construct(
        private readonly ResponseCache $responseCache,
    ) {}

    public function clear(): void
    {
        $this->responseCache->clear();
    }
}
