<?php

namespace App\Modules\SharedLinks\Infrastructure\Security;

use App\Models\SharedLink;
use App\Modules\SharedLinks\Domain\Contracts\ShareUnlockTokenServiceInterface;
use Illuminate\Support\Carbon;

class HmacShareUnlockTokenService implements ShareUnlockTokenServiceInterface
{
    public function issue(SharedLink $link): array
    {
        $ttlMinutes = max(5, (int) $this->configValue('sharing.unlock_token_ttl_minutes', 60));
        $candidateExpiry = Carbon::now()->addMinutes($ttlMinutes);

        $rawExpiresAt = $link->getAttributes()['expires_at'] ?? null;
        $linkExpiry = $rawExpiresAt !== null ? Carbon::parse($rawExpiresAt) : null;

        $expiresAt = $linkExpiry !== null && $linkExpiry->lessThan($candidateExpiry)
            ? $linkExpiry
            : $candidateExpiry;

        $payload = $this->base64UrlEncode("{$link->uuid}|{$expiresAt->getTimestamp()}");
        $signature = $this->sign($link, $payload);

        return [
            'token' => "{$payload}.{$signature}",
            'expires_at' => $expiresAt,
        ];
    }

    public function verify(SharedLink $link, ?string $unlockToken): bool
    {
        if (! is_string($unlockToken) || trim($unlockToken) === '') {
            return false;
        }

        $parts = explode('.', trim($unlockToken), 2);

        if (count($parts) !== 2) {
            return false;
        }

        [$payload, $providedSig] = $parts;

        $expectedSig = $this->sign($link, $payload);

        if (! hash_equals($expectedSig, $providedSig)) {
            return false;
        }

        $decoded = $this->base64UrlDecode($payload);

        if ($decoded === null) {
            return false;
        }

        $segments = explode('|', $decoded, 2);

        if (count($segments) !== 2) {
            return false;
        }

        [$uuid, $expRaw] = $segments;

        if (! hash_equals((string) $link->uuid, $uuid) || ! is_numeric($expRaw)) {
            return false;
        }

        return ((int) $expRaw) >= Carbon::now()->getTimestamp();
    }

    private function sign(SharedLink $link, string $payload): string
    {
        $appKey = (string) $this->configValue('app.key', 'share-unlock-fallback');
        $passwordFingerprint = substr((string) ($link->password_hash ?? ''), -20);
        $secret = "{$appKey}|{$link->token_hash}|{$passwordFingerprint}";

        return $this->base64UrlEncode(hash_hmac('sha256', $payload, $secret, true));
    }

    private function configValue(string $key, mixed $default): mixed
    {
        if (function_exists('app') && app()->bound('config')) {
            return config($key, $default);
        }

        return $default;
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $data): ?string
    {
        $remainder = strlen($data) % 4;
        $padded = $remainder > 0 ? $data.str_repeat('=', 4 - $remainder) : $data;
        $decoded = base64_decode(strtr($padded, '-_', '+/'), true);

        return is_string($decoded) ? $decoded : null;
    }
}
