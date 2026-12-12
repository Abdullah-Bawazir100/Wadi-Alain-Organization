<?php

namespace App\Modules\Users\Domain\Contracts;

use App\Shared\Mail\DTOs\UserCredentialsEmailDTO;

interface UserCredentialsDispatcherInterface
{
    public function dispatch(UserCredentialsEmailDTO $message): void;
}
