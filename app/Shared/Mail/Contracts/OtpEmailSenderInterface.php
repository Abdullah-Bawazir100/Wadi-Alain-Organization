<?php

namespace App\Shared\Mail\Contracts;

use App\Shared\Mail\DTOs\OtpEmailMessageDTO;
use App\Shared\Mail\Exceptions\OtpDeliveryFailedException;

interface OtpEmailSenderInterface
{
    /**
     * @throws OtpDeliveryFailedException
     */
    public function send(OtpEmailMessageDTO $message): void;
}
