<?php

namespace App\Shared\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class TrustedEmailRule implements ValidationRule
{
    private const BLOCKED_TLDS = [
        'local',
        'localhost',
        'internal',
        'invalid',
        'test',
        'lan',
        'home',
    ];

    /**
     * @param  list<string>|null  $blockedDomains
     */
    public function __construct(
        private readonly ?bool $checkDns = null,
        private readonly ?array $blockedDomains = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail('صيغة البريد الإلكتروني غير صحيحة.');

            return;
        }

        $email = strtolower(trim($value));
        $parts = explode('@', $email);

        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            $fail('صيغة البريد الإلكتروني غير صحيحة.');

            return;
        }

        $domain = rtrim($parts[1], '.');

        if (! str_contains($domain, '.') || str_contains($domain, '..')) {
            $fail('نطاق البريد الإلكتروني غير صالح.');

            return;
        }

        $tld = substr($domain, strrpos($domain, '.') + 1);

        if (in_array($tld, self::BLOCKED_TLDS, true)) {
            $fail('لا يُسمح باستخدام نطاق بريد إلكتروني وهمي أو محلي.');

            return;
        }

        if ($this->isBlockedDomain($domain)) {
            $fail('لا يُسمح باستخدام بريد إلكتروني مؤقت أو غير موثوق.');

            return;
        }

        if ($this->shouldCheckDns() && ! $this->hasValidDnsRecords($domain)) {
            $fail('نطاق البريد الإلكتروني غير صالح أو لا يستقبل رسائل.');
        }
    }

    private function isBlockedDomain(string $domain): bool
    {
        $blockedDomains = $this->blockedDomains ?? $this->configuredBlockedDomains();

        foreach ($blockedDomains as $blocked) {
            $blocked = strtolower(trim($blocked));

            if ($blocked === '') {
                continue;
            }

            if ($domain === $blocked || str_ends_with($domain, '.'.$blocked)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function configuredBlockedDomains(): array
    {
        $configured = function_exists('config') ? config('auth.email_validation.blocked_domains', []) : [];

        return is_array($configured) ? array_values($configured) : [];
    }

    private function shouldCheckDns(): bool
    {
        if ($this->checkDns !== null) {
            return $this->checkDns;
        }

        if (function_exists('app') && app()->environment('testing')) {
            return false;
        }

        return function_exists('config')
            ? (bool) config('auth.email_validation.check_dns', true)
            : false;
    }

    private function hasValidDnsRecords(string $domain): bool
    {
        $asciiDomain = function_exists('idn_to_ascii')
            ? (idn_to_ascii($domain, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46) ?: $domain)
            : $domain;

        return checkdnsrr($asciiDomain, 'MX') || checkdnsrr($asciiDomain, 'A');
    }
}
