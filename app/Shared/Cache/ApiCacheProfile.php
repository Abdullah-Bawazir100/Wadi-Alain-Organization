<?php

namespace App\Shared\Cache;

use App\Shared\Support\PublicEndpointUrl;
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
        $origin = PublicEndpointUrl::resolvePublicBaseUrl($request);
        $userSuffix = $userId !== null ? 'user-'.$userId : 'guest';

        return $origin !== ''
            ? $userSuffix.'-'.substr(sha1($origin), 0, 8)
            : $userSuffix;
    }
}
