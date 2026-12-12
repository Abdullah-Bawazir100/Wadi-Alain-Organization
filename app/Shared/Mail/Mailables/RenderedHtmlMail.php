<?php

namespace App\Shared\Mail\Mailables;

use App\Shared\Mail\DTOs\EmailPayloadDTO;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class RenderedHtmlMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly EmailPayloadDTO $payload,
    ) {}

    public function envelope(): Envelope
    {
        $replyTo = $this->payload->replyToEmail !== null && trim($this->payload->replyToEmail) !== ''
            ? [new Address(trim($this->payload->replyToEmail))]
            : [];

        return new Envelope(
            subject: $this->payload->subject,
            replyTo: $replyTo,
        );
    }

    public function content(): Content
    {
        return new Content(
            htmlString: $this->payload->htmlBody,
        );
    }
}
