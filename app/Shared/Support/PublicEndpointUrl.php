<?php

namespace App\Shared\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

final class PublicEndpointUrl
{
    /**
     * Docker/container internal service hostnames that a browser on the host machine cannot resolve.
     *
     * @var list<string>
     */
    private const INTERNAL_DOCKER_HOSTS = [
        'backend-nginx',
        'laravel_nginx',
        'laravel_app',
        'nginx',
        'app',
    ];

    /**
     * Build a browser-accessible signed endpoint URL, resolving proxy headers and
     * falling back to `app.url` when the request host is an internal Docker hostname.
     *
     * @param  array<string, mixed>  $parameters
     */
    public static function signedRoute(Request $request, string $routeName, array $parameters = []): string
    {
        $relativeUrl = URL::signedRoute($routeName, $parameters, absolute: false);
        $baseUrl = self::resolvePublicBaseUrl($request);

        return $baseUrl !== ''
            ? $baseUrl.$relativeUrl
            : url($relativeUrl);
    }

    public static function resolvePublicBaseUrl(Request $request): string
    {
        $host = strtolower(trim($request->getHost()));

        if ($host !== '' && ! self::isInternalHost($host)) {
            return rtrim($request->getSchemeAndHttpHost(), '/');
        }

        $configuredAppUrl = rtrim((string) config('app.url', ''), '/');

        if ($configuredAppUrl !== '') {
            return $configuredAppUrl;
        }

        return $host !== '' ? rtrim($request->getSchemeAndHttpHost(), '/') : '';
    }

    private static function isInternalHost(string $host): bool
    {
        if (in_array($host, self::INTERNAL_DOCKER_HOSTS, true)) {
            return true;
        }

        // Any bare single-label hostname (other than localhost) cannot be resolved by host browsers.
        return ! str_contains($host, '.')
            && ! str_contains($host, ':')
            && $host !== 'localhost';
    }
}
