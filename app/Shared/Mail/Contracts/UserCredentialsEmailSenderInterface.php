<?php

namespace App\Shared\Mail\Contracts;

use App\Shared\Mail\DTOs\EmailDispatchResultDTO;
use App\Shared\Mail\DTOs\UserCredentialsEmailDTO;
use App\Shared\Mail\Exceptions\EmailDeliveryFailedException;

interface UserCredentialsEmailSenderInterface
{
    /**
     * @throws EmailDeliveryFailedException
     */
    public function send(UserCredentialsEmailDTO $message): EmailDispatchResultDTO;
}
