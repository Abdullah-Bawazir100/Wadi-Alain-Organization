<?php

namespace Tests\Unit\Shared;

use App\Shared\Rules\TrustedEmailRule;
use PHPUnit\Framework\TestCase;

class TrustedEmailRuleTest extends TestCase
{
    public function test_accepts_trusted_standard_emails(): void
    {
        $rule = new TrustedEmailRule(
            checkDns: false,
            blockedDomains: ['yopmail.com', 'mailinator.com', 'mohmal.com']
        );

        $failed = false;
        $rule->validate('email', 'ahmed.ali@gmail.com', function () use (&$failed): void {
            $failed = true;
        });

        $this->assertFalse($failed);
    }

    public function test_rejects_disposable_and_subdomain_blocked_domains(): void
    {
        $rule = new TrustedEmailRule(
            checkDns: false,
            blockedDomains: ['yopmail.com', 'mailinator.com', 'mohmal.com']
        );

        foreach (['user@yopmail.com', 'user@sub.mailinator.com', 'USER@MOHMAL.COM'] as $suspicious) {
            $message = null;
            $rule->validate('email', $suspicious, function (string $msg) use (&$message): void {
                $message = $msg;
            });

            $this->assertSame('لا يُسمح باستخدام بريد إلكتروني مؤقت أو غير موثوق.', $message);
        }
    }

    public function test_rejects_fake_local_tlds_and_missing_tld(): void
    {
        $rule = new TrustedEmailRule(checkDns: false, blockedDomains: []);

        $tldError = null;
        $rule->validate('email', 'admin@server.local', function (string $msg) use (&$tldError): void {
            $tldError = $msg;
        });
        $this->assertSame('لا يُسمح باستخدام نطاق بريد إلكتروني وهمي أو محلي.', $tldError);

        $domainError = null;
        $rule->validate('email', 'admin@localhost', function (string $msg) use (&$domainError): void {
            $domainError = $msg;
        });
        $this->assertSame('نطاق البريد الإلكتروني غير صالح.', $domainError);
    }
}
