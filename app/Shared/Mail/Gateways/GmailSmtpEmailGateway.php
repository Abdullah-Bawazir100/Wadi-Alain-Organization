<?php

namespace App\Shared\Mail\Gateways;

use App\Shared\Mail\Contracts\EmailGatewayInterface;
use App\Shared\Mail\DTOs\EmailDispatchResultDTO;
use App\Shared\Mail\DTOs\EmailPayloadDTO;
use App\Shared\Mail\Exceptions\EmailDeliveryFailedException;
use App\Shared\Mail\Mailables\RenderedHtmlMail;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Mail\Factory as MailFactory;
use Illuminate\Support\Facades\Log;
use Throwable;

class GmailSmtpEmailGateway implements EmailGatewayInterface
{
    public function __construct(
        private readonly MailFactory $mailFactory,
    ) {}

    public function send(EmailPayloadDTO $payload): EmailDispatchResultDTO
    {
        $mailerName = trim((string) config('email_service.gmail_smtp.mailer', 'gmail_smtp'));
        $host = trim((string) config("mail.mailers.{$mailerName}.host", ''));
        $username = trim((string) config("mail.mailers.{$mailerName}.username", ''));
        $password = (string) config("mail.mailers.{$mailerName}.password", '');
        $fromAddress = trim((string) (
            config('email_service.gmail_smtp.from.address')
            ?: $username
            ?: config('email_service.from.address')
            ?: config('mail.from.address')
            ?: ''
        ));
        $fromName = trim((string) (
            config('email_service.gmail_smtp.from.name')
            ?: config('email_service.from.name')
            ?: config('mail.from.name')
            ?: ''
        ));

        if ($mailerName === '' || $host === '' || $username === '' || trim($password) === '' || $fromAddress === '') {
            Log::error('Gmail SMTP email gateway is not configured properly.', [
                'mailer' => $mailerName,
                'has_host' => $host !== '',
                'has_username' => $username !== '',
                'has_password' => trim($password) !== '',
                'has_from_address' => $fromAddress !== '',
            ]);

            throw new EmailDeliveryFailedException('خدمة إرسال البريد الإلكتروني (Gmail SMTP) غير مهيأة بشكل كامل.');
        }

        $mailable = $payload->mailable ?? new RenderedHtmlMail($payload);
        $mailable->from($fromAddress, $fromName !== '' ? $fromName : null);

        if ($payload->replyToEmail !== null && trim($payload->replyToEmail) !== '') {
            $mailable->replyTo(trim($payload->replyToEmail));
        }

        try {
            $sentMessage = $this->mailFactory
                ->mailer($mailerName)
                ->to($payload->toEmail, $payload->toName)
                ->send($mailable);
        } catch (EmailDeliveryFailedException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            Log::error('Gmail SMTP gateway failed to deliver email.', [
                'mailer' => $mailerName,
                'host' => $host,
                'port' => config("mail.mailers.{$mailerName}.port"),
                'scheme' => config("mail.mailers.{$mailerName}.scheme"),
                'recipient_email' => $payload->toEmail,
                'subject' => $payload->subject,
                'error' => $exception->getMessage(),
            ]);

            throw new EmailDeliveryFailedException(previous: $exception);
        }

        $messageId = $sentMessage !== null && method_exists($sentMessage, 'getMessageId')
            ? $sentMessage->getMessageId()
            : null;

        return new EmailDispatchResultDTO(
            provider: 'gmail_smtp',
            messageId: is_string($messageId) && $messageId !== '' ? $messageId : null,
            sentAt: CarbonImmutable::now(),
        );
    }
}
