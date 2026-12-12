<?php

namespace App\Shared\Mail\DTOs;

use Illuminate\Mail\Mailable;

final readonly class EmailPayloadDTO
{
    /**
     * @param  array<string, string>  $tags
     */
    public function __construct(
        public string $toEmail,
        public string $toName,
        public string $subject,
        public string $htmlBody,
        public ?string $textBody = null,
        public ?string $replyToEmail = null,
        public array $tags = [],
        public ?Mailable $mailable = null,
    ) {}
}
