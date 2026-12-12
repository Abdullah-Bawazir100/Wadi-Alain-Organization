<?php

namespace App\Shared\Mail\Services;

use App\Shared\Mail\Contracts\EmailGatewayInterface;
use App\Shared\Mail\Contracts\OtpEmailSenderInterface;
use App\Shared\Mail\DTOs\EmailPayloadDTO;
use App\Shared\Mail\DTOs\OtpEmailMessageDTO;
use App\Shared\Mail\Exceptions\OtpDeliveryFailedException;
use App\Shared\Mail\Mailables\OtpCodeMail;
use App\Shared\Mail\Renderers\BladeEmailViewRenderer;
use Illuminate\Support\Facades\Log;
use Throwable;

class GatewayOtpEmailSender implements OtpEmailSenderInterface
{
    public function __construct(
        private readonly EmailGatewayInterface $emailGateway,
        private readonly BladeEmailViewRenderer $renderer,
    ) {}

    public function send(OtpEmailMessageDTO $message): void
    {
        $organizationName = (string) (config('email_service.from.name')
            ?: config('sharing.organization_name', 'مؤسسة وادي العين للتنمية الاجتماعية'));

        try {
            $html = $this->renderer->render('emails.auth.otp-code', OtpCodeMail::viewData($message));

            $this->emailGateway->send(new EmailPayloadDTO(
                toEmail: $message->recipientEmail,
                toName: $message->recipientName,
                subject: OtpCodeMail::subjectPrefix($message->purpose).' - '.$organizationName,
                htmlBody: $html,
                tags: [
                    'category' => 'otp',
                    'purpose' => $message->purpose,
                ],
                mailable: new OtpCodeMail($message),
            ));
        } catch (OtpDeliveryFailedException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            Log::error('Failed to deliver OTP email via email gateway.', [
                'recipient_email' => $message->recipientEmail,
                'purpose' => $message->purpose,
                'error' => $exception->getMessage(),
            ]);

            throw new OtpDeliveryFailedException(previous: $exception);
        }
    }
}
