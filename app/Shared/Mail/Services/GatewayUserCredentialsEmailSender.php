<?php

namespace App\Shared\Mail\Services;

use App\Shared\Mail\Contracts\EmailGatewayInterface;
use App\Shared\Mail\Contracts\UserCredentialsEmailSenderInterface;
use App\Shared\Mail\DTOs\EmailDispatchResultDTO;
use App\Shared\Mail\DTOs\EmailPayloadDTO;
use App\Shared\Mail\DTOs\UserCredentialsEmailDTO;
use App\Shared\Mail\Mailables\UserCredentialsMail;
use App\Shared\Mail\Renderers\BladeEmailViewRenderer;

class GatewayUserCredentialsEmailSender implements UserCredentialsEmailSenderInterface
{
    public function __construct(
        private readonly EmailGatewayInterface $emailGateway,
        private readonly BladeEmailViewRenderer $renderer,
    ) {}

    public function send(UserCredentialsEmailDTO $message): EmailDispatchResultDTO
    {
        $organizationName = (string) (config('email_service.from.name')
            ?: config('sharing.organization_name', 'مؤسسة وادي العين للتنمية الاجتماعية'));

        $html = $this->renderer->render(
            'emails.users.credentials',
            UserCredentialsMail::viewData($message),
        );

        return $this->emailGateway->send(new EmailPayloadDTO(
            toEmail: $message->recipientEmail,
            toName: $message->recipientName,
            subject: 'بيانات تسجيل الدخول - '.$organizationName,
            htmlBody: $html,
            tags: [
                'category' => 'user_credentials',
            ],
            mailable: new UserCredentialsMail($message),
        ));
    }
}
