<?php

namespace App\Shared\Mail\Contracts;

use App\Shared\Mail\DTOs\EmailDispatchResultDTO;
use App\Shared\Mail\DTOs\EmailPayloadDTO;
use App\Shared\Mail\Exceptions\EmailDeliveryFailedException;

interface EmailGatewayInterface
{
    /**
     * Dispatch an outbound email message through the active configured provider.
     *
     * @throws EmailDeliveryFailedException
     */
    public function send(EmailPayloadDTO $payload): EmailDispatchResultDTO;
}
