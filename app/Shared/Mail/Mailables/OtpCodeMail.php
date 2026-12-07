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
        $subject = match ($this->otpMessage->purpose) {
            'password_reset' => 'رمز استعادة كلمة المرور',
            default => 'رمز التحقق',
        };

        return new Envelope(
            subject: $subject.' - '.config('app.name', 'مؤسسة وادي العين'),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.auth.otp-code',
            with: [
                'recipientName' => $this->otpMessage->recipientName,
                'code' => $this->otpMessage->code,
                'expiresDuration' => $this->otpMessage->expiresDurationArabic(),
                'expiresInSeconds' => $this->otpMessage->expiresInSeconds,
                'purpose' => $this->otpMessage->purpose,
            ],
        );
    }
}
