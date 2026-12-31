<?php

use App\Models\SystemSetting;
use App\Modules\Backups\Application\Jobs\RunBackupJob;
use App\Modules\Settings\Domain\Enums\SettingKey;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::job(
    new RunBackupJob(trigger: 'scheduled'),
    queue: (string) config('backup.queue', 'backups')
)
    ->everyMinute()
    ->when(static function (): bool {
        $fallback = (string) config('backup.schedule_time', '02:00');
        $targetTime = $fallback;

        try {
            $stored = SystemSetting::query()
                ->where('key', SettingKey::BACKUP_SCHEDULE_TIME->value)
                ->value('value');

            if (is_string($stored) && preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', trim($stored)) === 1) {
                $targetTime = trim($stored);
            }
        } catch (Throwable) {
            // Safely fall back to config/env when database is unavailable
        }

        $timezone = (string) config('backup.schedule_timezone', 'Asia/Aden');

        try {
            $currentTime = now($timezone)->format('H:i');
        } catch (Throwable) {
            $currentTime = now('UTC')->format('H:i');
        }

        return $currentTime === $targetTime;
    })
    ->withoutOverlapping()
    ->onOneServer();
