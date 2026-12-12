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

class LaravelMailEmailGateway implements EmailGatewayInterface
{
    public function __construct(
        private readonly MailFactory $mailFactory,
    ) {}

    public function send(EmailPayloadDTO $payload): EmailDispatchResultDTO
    {
        $mailable = $payload->mailable ?? new RenderedHtmlMail($payload);

        try {
            $this->mailFactory
                ->to($payload->toEmail, $payload->toName)
                ->send($mailable);
        } catch (EmailDeliveryFailedException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            Log::error('Laravel mail gateway failed to deliver email.', [
                'recipient_email' => $payload->toEmail,
                'subject' => $payload->subject,
                'error' => $exception->getMessage(),
            ]);

            throw new EmailDeliveryFailedException(previous: $exception);
        }

        return new EmailDispatchResultDTO(
            provider: 'laravel_mail',
            messageId: null,
            sentAt: CarbonImmutable::now(),
        );
    }
}
