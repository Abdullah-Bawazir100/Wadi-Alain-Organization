<?php

namespace App\Modules\SharedLinks\Infrastructure\Security;

use App\Modules\SharedLinks\Domain\Contracts\ShareTokenGeneratorInterface;
use Illuminate\Support\Facades\Crypt;
use Throwable;

class CryptoShareTokenGenerator implements ShareTokenGeneratorInterface
{
    public function generatePlainToken(): string
    {
        return bin2hex(random_bytes(32));
    }

    public function hashToken(string $plainToken): string
    {
        return hash('sha256', trim($plainToken));
    }

    public function encryptToken(string $plainToken): string
    {
        return Crypt::encryptString($plainToken);
    }

    public function decryptToken(string $encryptedToken): ?string
    {
        if (trim($encryptedToken) === '') {
            return null;
        }

        try {
            return Crypt::decryptString($encryptedToken);
        } catch (Throwable) {
            return null;
        }
    }

    public function buildPublicUrl(string $plainToken): string
    {
        $hasConfig = function_exists('app') && app()->bound('config');
        $baseUrl = $hasConfig
            ? (string) config('sharing.frontend_url', config('app.url', 'http://localhost'))
            : 'http://localhost';
        $prefix = $hasConfig
            ? (string) config('sharing.public_path_prefix', 'share')
            : 'share';

        $cleanBase = rtrim($baseUrl, '/');
        $cleanPrefix = trim($prefix, '/');

        return $cleanPrefix !== ''
            ? "{$cleanBase}/{$cleanPrefix}/{$plainToken}"
            : "{$cleanBase}/{$plainToken}";
    }
}
