<?php

namespace App\Modules\ActivityLogs\Infrastructure\Services;

use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use Spatie\Activitylog\Support\ActivityLogger;

class SpatieActivityLogger implements ActivityLoggerInterface
{
    public function record(RecordActivityDTO $dto): void
    {
        $logger = app(ActivityLogger::class)
            ->useLog($dto->logName)
            ->event($dto->event);

        if ($dto->subject !== null) {
            $logger->performedOn($dto->subject);
        }

        if ($dto->causer !== null) {
            $logger->causedBy($dto->causer);
        }

        if ($dto->changes !== []) {
            $logger->withChanges($dto->changes);
        }

        if ($dto->properties !== []) {
            $logger->withProperties($dto->properties);
        }

        $logger->log($dto->description);
    }
}
