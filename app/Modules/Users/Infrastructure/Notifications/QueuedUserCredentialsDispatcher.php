<?php

namespace App\Modules\Users\Infrastructure\Notifications;

use App\Modules\Users\Application\Jobs\SendUserCredentialsEmailJob;
use App\Modules\Users\Domain\Contracts\UserCredentialsDispatcherInterface;
use App\Shared\Mail\DTOs\UserCredentialsEmailDTO;

class QueuedUserCredentialsDispatcher implements UserCredentialsDispatcherInterface
{
    public function dispatch(UserCredentialsEmailDTO $message): void
    {
        SendUserCredentialsEmailJob::dispatch($message);
    }
}
