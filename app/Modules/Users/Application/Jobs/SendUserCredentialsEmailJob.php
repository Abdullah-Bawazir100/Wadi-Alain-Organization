<?php

namespace App\Modules\Users\Application\Jobs;

use App\Shared\Mail\Contracts\UserCredentialsEmailSenderInterface;
use App\Shared\Mail\DTOs\UserCredentialsEmailDTO;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class SendUserCredentialsEmailJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 30;

    public function __construct(
        public readonly UserCredentialsEmailDTO $credentialsMessage,
    ) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 30, 60];
    }

    public function handle(UserCredentialsEmailSenderInterface $sender): void
    {
        $sender->send($this->credentialsMessage);
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Queued user credentials email failed after retries.', [
            'recipient_email' => $this->credentialsMessage->recipientEmail,
            'user_name' => $this->credentialsMessage->userName,
            'error' => $exception?->getMessage(),
        ]);
    }
}
