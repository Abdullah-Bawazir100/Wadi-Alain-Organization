<?php

namespace App\Shared\Mail\Mailables;

use App\Shared\Mail\DTOs\OtpEmailMessageDTO;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OtpCodeMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly OtpEmailMessageDTO $otpMessage,
    ) {}

    public function envelope(): Envelope
    {
        $organizationName = (string) (config('email_service.from.name')
            ?: config('sharing.organization_name', 'مؤسسة وادي العين للتنمية الاجتماعية'));

        return new Envelope(
            subject: self::subjectPrefix($this->otpMessage->purpose).' - '.$organizationName,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.auth.otp-code',
            with: self::viewData($this->otpMessage),
        );
    }

    public static function subjectPrefix(string $purpose): string
    {
        return match ($purpose) {
            'password_reset' => 'رمز استعادة كلمة المرور',
            default => 'رمز التحقق',
        };
    }

    /**
     * @return array<string, mixed>
     */
    public static function viewData(OtpEmailMessageDTO $message): array
    {
        $organizationName = (string) (config('email_service.from.name')
            ?: config('sharing.organization_name', 'مؤسسة وادي العين للتنمية الاجتماعية'));

        return [
            'organizationName' => $organizationName,
            'recipientName' => $message->recipientName,
            'code' => $message->code,
            'expiresDuration' => $message->expiresDurationArabic(),
            'expiresInSeconds' => $message->expiresInSeconds,
            'purpose' => $message->purpose,
        ];
    }
}
