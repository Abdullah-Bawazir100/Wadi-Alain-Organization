<?php

namespace App\Shared\Cache;

use Illuminate\Http\Request;
use Spatie\ResponseCache\CacheProfiles\CacheAllSuccessfulGetRequests;
use Spatie\ResponseCache\Enums\HttpMethod;

class ApiCacheProfile extends CacheAllSuccessfulGetRequests
{
    public function shouldCacheRequest(Request $request): bool
    {
        if ($this->isRunningInConsole()) {
            return false;
        }

        return $request->isMethod(HttpMethod::Get->value);
    }

    public function useCacheNameSuffix(Request $request): string
    {
        $userId = $request->user()?->getKey();

        return $userId !== null ? 'user-'.$userId : '';
    }
}
