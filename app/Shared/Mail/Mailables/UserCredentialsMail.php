<?php

namespace App\Shared\Mail\Mailables;

use App\Shared\Mail\DTOs\UserCredentialsEmailDTO;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class UserCredentialsMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly UserCredentialsEmailDTO $credentialsMessage,
    ) {}

    public function envelope(): Envelope
    {
        $organizationName = (string) (config('email_service.from.name')
            ?: config('sharing.organization_name', 'مؤسسة وادي العين للتنمية الاجتماعية'));

        return new Envelope(
            subject: 'بيانات تسجيل الدخول - '.$organizationName,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.users.credentials',
            with: self::viewData($this->credentialsMessage),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public static function viewData(UserCredentialsEmailDTO $message): array
    {
        $organizationName = (string) (config('email_service.from.name')
            ?: config('sharing.organization_name', 'مؤسسة وادي العين للتنمية الاجتماعية'));

        $fallbackLoginUrl = trim((string) (config('app.frontend_url') ?: config('app.url', '')));
        $loginUrl = $message->loginUrl !== null && trim($message->loginUrl) !== ''
            ? trim($message->loginUrl)
            : ($fallbackLoginUrl !== '' ? $fallbackLoginUrl : null);

        return [
            'organizationName' => $organizationName,
            'recipientName' => $message->recipientName,
            'recipientEmail' => $message->recipientEmail,
            'userName' => $message->userName,
            'temporaryPassword' => $message->temporaryPassword,
            'mustChangePassword' => $message->mustChangePassword,
            'loginUrl' => $loginUrl,
        ];
    }
}
