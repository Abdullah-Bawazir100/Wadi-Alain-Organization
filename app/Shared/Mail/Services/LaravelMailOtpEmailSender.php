<?php

namespace App\Shared\Mail\Services;

use App\Shared\Mail\Contracts\OtpEmailSenderInterface;
use App\Shared\Mail\DTOs\OtpEmailMessageDTO;
use App\Shared\Mail\Exceptions\OtpDeliveryFailedException;
use App\Shared\Mail\Mailables\OtpCodeMail;
use Illuminate\Contracts\Mail\Factory as MailFactory;
use Illuminate\Support\Facades\Log;
use Throwable;

class LaravelMailOtpEmailSender implements OtpEmailSenderInterface
{
    public function __construct(
        private readonly MailFactory $mailFactory,
    ) {}

    public function send(OtpEmailMessageDTO $message): void
    {
        try {
            $this->mailFactory
                ->to($message->recipientEmail, $message->recipientName)
                ->send(new OtpCodeMail($message));
        } catch (OtpDeliveryFailedException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            Log::error('Failed to deliver OTP email.', [
                'recipient_email' => $message->recipientEmail,
                'purpose' => $message->purpose,
                'error' => $exception->getMessage(),
            ]);

            throw new OtpDeliveryFailedException(previous: $exception);
        }
    }
}
