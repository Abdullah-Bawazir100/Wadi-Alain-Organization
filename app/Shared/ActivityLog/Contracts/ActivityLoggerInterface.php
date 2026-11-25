<?php

namespace App\Shared\ActivityLog\Contracts;

use App\Shared\ActivityLog\DTOs\RecordActivityDTO;

interface ActivityLoggerInterface
{
    public function record(RecordActivityDTO $dto): void;
}
