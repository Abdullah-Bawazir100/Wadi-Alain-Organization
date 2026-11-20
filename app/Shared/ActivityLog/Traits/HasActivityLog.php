<?php

namespace App\Shared\ActivityLog\Traits;

use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

trait HasActivityLog
{
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName($this->activityLogName())
            ->logOnly($this->activityLogAttributes())
            ->logExcept($this->activityLogExceptAttributes())
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->setDescriptionForEvent(fn (string $eventName): string => $this->activityLogDescription($eventName));
    }

    /**
     * Execute a callback without triggering automatic model event logs.
     * Useful when an Action records a custom semantic event (e.g. activated/deactivated).
     *
     * @template TReturn
     *
     * @param  callable(static): TReturn  $callback
     * @return TReturn
     */
    public function withoutActivityLogging(callable $callback): mixed
    {
        $this->disableLogging();

        try {
            return $callback($this);
        } finally {
            $this->enableLogging();
        }
    }

    /**
     * Module / log channel name (defaults to the model's table name).
     */
    protected function activityLogName(): string
    {
        return $this->getTable();
    }

    /**
     * Attributes tracked for automatic model event logging.
     *
     * @return array<int, string>
     */
    protected function activityLogAttributes(): array
    {
        return $this->getFillable();
    }

    /**
     * Sensitive attributes excluded from logs by default.
     *
     * @return array<int, string>
     */
    protected function activityLogExceptAttributes(): array
    {
        return [
            'password',
            'remember_token',
        ];
    }

    /**
     * Human-readable description for automatic CRUD events.
     */
    protected function activityLogDescription(string $eventName): string
    {
        $module = $this->activityLogName();

        return match ($eventName) {
            'created' => "تم إنشاء سجل في {$module}.",
            'updated' => "تم تحديث سجل في {$module}.",
            'deleted' => "تم حذف سجل في {$module}.",
            default => "تم تنفيذ العملية ({$eventName}) في {$module}.",
        };
    }
}
