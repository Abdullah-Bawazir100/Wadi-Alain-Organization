<?php

namespace Tests\Unit\Mail;

use App\Shared\Mail\Contracts\EmailGatewayInterface;
use App\Shared\Mail\Contracts\OtpEmailSenderInterface;
use App\Shared\Mail\Contracts\UserCredentialsEmailSenderInterface;
use App\Shared\Mail\DTOs\EmailPayloadDTO;
use App\Shared\Mail\DTOs\OtpEmailMessageDTO;
use App\Shared\Mail\DTOs\UserCredentialsEmailDTO;
use App\Shared\Mail\Exceptions\EmailDeliveryFailedException;
use App\Shared\Mail\Exceptions\OtpDeliveryFailedException;
use App\Shared\Mail\Gateways\LaravelMailEmailGateway;
use App\Shared\Mail\Gateways\ResendEmailGateway;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class EmailGatewayComponentTest extends TestCase
{
    public function test_container_swaps_email_gateway_implementation_based_on_driver_config(): void
    {
        config(['email_service.driver' => 'resend']);
        $this->assertInstanceOf(ResendEmailGateway::class, app(EmailGatewayInterface::class));

        config(['email_service.driver' => 'laravel_mail']);
        $this->assertInstanceOf(LaravelMailEmailGateway::class, app(EmailGatewayInterface::class));
    }

    public function test_resend_gateway_dispatches_expected_http_payload_and_handles_failures(): void
    {
        config([
            'email_service.driver' => 'resend',
            'email_service.resend.api_key' => 're_test_dummy_key',
            'email_service.resend.endpoint' => 'https://api.resend.com/emails',
            'email_service.from.address' => 'onboarding@resend.dev',
            'email_service.from.name' => 'مؤسسة وادي العين للتنمية الاجتماعية',
        ]);

        Http::fake([
            'https://api.resend.com/emails' => Http::sequence()
                ->push(['id' => 'msg_resend_123'], 200)
                ->push(['name' => 'validation_error', 'message' => 'Domain not verified'], 422),
        ]);

        /** @var EmailGatewayInterface $gateway */
        $gateway = app(EmailGatewayInterface::class);
        $result = $gateway->send(new EmailPayloadDTO(
            toEmail: 'employee@gmail.com',
            toName: 'أحمد سالم',
            subject: 'رسالة اختبار',
            htmlBody: '<p>مرحباً</p>',
            tags: ['category' => 'user_credentials'],
        ));

        $this->assertSame('resend', $result->provider);
        $this->assertSame('msg_resend_123', $result->messageId);

        Http::assertSent(static function (HttpClientRequest $request): bool {
            return $request->url() === 'https://api.resend.com/emails'
                && $request->hasHeader('Authorization', 'Bearer re_test_dummy_key')
                && $request['from'] === 'مؤسسة وادي العين للتنمية الاجتماعية <onboarding@resend.dev>'
                && $request['to'] === ['employee@gmail.com']
                && $request['subject'] === 'رسالة اختبار'
                && $request['html'] === '<p>مرحباً</p>';
        });

        // 422/403 from Resend translates into EmailDeliveryFailedException (503)
        $this->expectException(EmailDeliveryFailedException::class);
        $gateway->send(new EmailPayloadDTO(
            toEmail: 'employee@gmail.com',
            toName: 'أحمد سالم',
            subject: 'فشل متوقع',
            htmlBody: '<p>test</p>',
        ));
    }

    public function test_resend_gateway_rejects_missing_credentials(): void
    {
        config([
            'email_service.driver' => 'resend',
            'email_service.resend.api_key' => '',
            'services.resend.key' => '',
            'email_service.from.address' => 'onboarding@resend.dev',
        ]);

        /** @var EmailGatewayInterface $gateway */
        $gateway = app(EmailGatewayInterface::class);

        $this->expectException(EmailDeliveryFailedException::class);
        $gateway->send(new EmailPayloadDTO(
            toEmail: 'employee@gmail.com',
            toName: 'أحمد',
            subject: 'اختبار',
            htmlBody: '<p>Hi</p>',
        ));
    }

    public function test_credentials_and_otp_senders_render_branded_arabic_emails_through_resend_gateway(): void
    {
        config([
            'email_service.driver' => 'resend',
            'email_service.resend.api_key' => 're_test_dummy_key',
            'email_service.resend.endpoint' => 'https://api.resend.com/emails',
            'email_service.from.address' => 'onboarding@resend.dev',
            'email_service.from.name' => 'مؤسسة وادي العين للتنمية الاجتماعية',
            'app.frontend_url' => 'https://archive.wadi-alain.test',
        ]);

        Http::fake([
            'https://api.resend.com/emails' => Http::sequence()
                ->push(['id' => 'cred_01'], 200)
                ->push(['id' => 'otp_01'], 200)
                ->push(['message' => 'Service unavailable'], 500),
        ]);

        /** @var UserCredentialsEmailSenderInterface $credentialsSender */
        $credentialsSender = app(UserCredentialsEmailSenderInterface::class);
        $credResult = $credentialsSender->send(new UserCredentialsEmailDTO(
            recipientEmail: 'nasser@gmail.com',
            recipientName: 'ناصر علي',
            userName: '771234567',
            temporaryPassword: 'ab12cd',
            mustChangePassword: true,
        ));

        $this->assertSame('cred_01', $credResult->messageId);

        /** @var OtpEmailSenderInterface $otpSender */
        $otpSender = app(OtpEmailSenderInterface::class);
        $otpSender->send(new OtpEmailMessageDTO(
            recipientEmail: 'nasser@gmail.com',
            recipientName: 'ناصر علي',
            code: '654321',
            expiresInSeconds: 120,
        ));

        $recorded = Http::recorded();
        $this->assertCount(2, $recorded);
        $this->assertStringContainsString('771234567', $recorded[0][0]['html']);
        $this->assertStringContainsString('ab12cd', $recorded[0][0]['html']);
        $this->assertStringContainsString('https://archive.wadi-alain.test', $recorded[0][0]['html']);
        $this->assertStringContainsString('654321', $recorded[1][0]['html']);

        $this->expectException(OtpDeliveryFailedException::class);
        $otpSender->send(new OtpEmailMessageDTO(
            recipientEmail: 'nasser@gmail.com',
            recipientName: 'ناصر علي',
            code: '112233',
            expiresInSeconds: 120,
        ));
    }
}
