<?php

namespace App\Shared\Cache\Contracts;

interface ResponseCacheInvalidatorInterface
{
    public function clear(): void;
}
