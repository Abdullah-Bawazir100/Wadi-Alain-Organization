<?php

namespace App\Modules\AI\Application\Tools;

use App\Models\Department;
use App\Models\User;
use App\Modules\ActivityLogs\Application\Actions\GetActivityLogsAction;
use App\Modules\ActivityLogs\Application\Actions\GetActivityLogStatsAction;
use App\Modules\ActivityLogs\Application\DTOs\ActivityLogFilterDTO;
use App\Modules\Archive\Application\Actions\ListFilesAction;
use App\Modules\Archive\Application\DTOs\FileFilterDTO;
use App\Modules\Departments\Application\Actions\GetDepartmentStatsAction;
use App\Modules\Departments\Application\Actions\GetDepartmentsUsersStatsAction;
use App\Modules\Identity\Application\Actions\GetRoleStatsAction;
use App\Modules\Identity\Domain\Enums\SystemPermission;
use App\Modules\Settings\Application\Actions\GetSystemSettingsAction;
use App\Modules\Users\Application\Actions\GetUserStatsAction;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Ai\Tools\Request;
use Spatie\Activitylog\Models\Activity;

class SummarizeDataTool extends AbstractReadOnlyTool
{
    private const TOPICS = [
        'system_overview',
        'departments_breakdown',
        'recent_activity',
        'archive_overview',
        'security_settings',
    ];

    public function __construct(
        private readonly GetUserStatsAction $getUserStatsAction,
        private readonly GetDepartmentStatsAction $getDepartmentStatsAction,
        private readonly GetDepartmentsUsersStatsAction $getDepartmentsUsersStatsAction,
        private readonly GetRoleStatsAction $getRoleStatsAction,
        private readonly GetActivityLogStatsAction $getActivityLogStatsAction,
        private readonly GetActivityLogsAction $getActivityLogsAction,
        private readonly ListFilesAction $listFilesAction,
        private readonly GetSystemSettingsAction $getSystemSettingsAction,
    ) {}

    public function name(): string
    {
        return 'summarize_data';
    }

    public function description(): string
    {
        return 'Compile a structured, permission-checked snapshot of real system data for summarization (system_overview, departments_breakdown, recent_activity, archive_overview, or security_settings).';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'topic' => $schema->string()
                ->enum(self::TOPICS)
                ->description('Data summary topic.')
                ->required(),
            'period' => $schema->string()
                ->enum(['today', 'week', 'month', 'all'])
                ->description('Optional period for recent_activity summary.'),
        ];
    }

    public function handle(Request $request): string
    {
        return $this->executeSafely(
            $request,
            [
                'topic' => ['required', 'string', Rule::in(self::TOPICS)],
                'period' => ['nullable', 'string', Rule::in(['today', 'week', 'month', 'all'])],
            ],
            function (User $actor) use ($request): array {
                $topic = (string) $request->string('topic');
                $period = (string) ($request['period'] ?? 'week');

                return match ($topic) {
                    'system_overview' => $this->summarizeSystemOverview($actor),
                    'departments_breakdown' => $this->summarizeDepartments($actor),
                    'recent_activity' => $this->summarizeRecentActivity($actor, $period),
                    'archive_overview' => $this->summarizeArchive($actor),
                    'security_settings' => $this->summarizeSecuritySettings($actor),
                };
            }
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function summarizeSystemOverview(User $actor): array
    {
        $summary = [
            'topic' => 'system_overview',
            'actor' => [
                'name' => (string) $actor->name,
                'departments_count' => $actor->departments()->count(),
            ],
            'available_modules' => [],
        ];

        if ($this->hasPermission($actor, SystemPermission::USERS_VIEW_STATS)) {
            $u = $this->getUserStatsAction->execute();
            $summary['available_modules']['users'] = [
                'total' => $u->total,
                'active' => $u->active,
                'inactive' => $u->inactive,
                'super_admins' => $u->superAdmins,
            ];
        }

        if ($this->hasPermission($actor, SystemPermission::DEPARTMENTS_VIEW_STATS)) {
            $d = $this->getDepartmentStatsAction->execute();
            $summary['available_modules']['departments'] = [
                'total' => $d->total,
                'active' => $d->active,
                'inactive' => $d->inactive,
            ];
        }

        if ($this->hasPermission($actor, SystemPermission::ROLES_VIEW)) {
            $r = $this->getRoleStatsAction->execute();
            $summary['available_modules']['roles'] = [
                'roles_count' => $r->rolesCount,
                'templates_count' => $r->templatesCount,
                'custom_roles_count' => $r->customRolesCount,
            ];
        }

        if ($this->hasPermission($actor, SystemPermission::ACTIVITY_LOGS_VIEW_STATS)) {
            $a = $this->getActivityLogStatsAction->execute();
            $summary['available_modules']['activity_logs'] = [
                'total' => $a->total,
                'today_count' => $a->todayCount,
                'by_module' => $a->byModule,
            ];
        }

        if ($this->hasPermission($actor, SystemPermission::ARCHIVE_VIEW)) {
            $files = $this->listFilesAction->execute(FileFilterDTO::fromArray(['per_page' => 5]), $actor);
            $summary['available_modules']['archive'] = [
                'accessible_files_total' => $files->total(),
            ];
        }

        return $summary;
    }

    /**
     * @return array<string, mixed>
     */
    private function summarizeDepartments(User $actor): array
    {
        if (! $this->hasPermission($actor, SystemPermission::DEPARTMENTS_VIEW_STATS)) {
            return json_decode($this->permissionDenied(SystemPermission::DEPARTMENTS_VIEW_STATS), true);
        }

        $stats = $this->getDepartmentStatsAction->execute();
        $breakdown = $this->getDepartmentsUsersStatsAction->execute(15);

        return [
            'topic' => 'departments_breakdown',
            'totals' => [
                'total' => $stats->total,
                'active' => $stats->active,
                'inactive' => $stats->inactive,
            ],
            'departments' => collect($breakdown->items())->map(static fn (Department $dept): array => [
                'id' => (int) $dept->id,
                'name' => (string) $dept->name,
                'is_active' => (bool) $dept->is_active,
                'users_count' => (int) ($dept->users_count ?? 0),
            ])->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function summarizeRecentActivity(User $actor, string $period): array
    {
        if (! $this->hasPermission($actor, SystemPermission::ACTIVITY_LOGS_VIEW)) {
            return json_decode($this->permissionDenied(SystemPermission::ACTIVITY_LOGS_VIEW), true);
        }

        $logs = $this->getActivityLogsAction->execute(ActivityLogFilterDTO::fromArray([
            'period' => $period,
            'per_page' => 15,
        ]));

        return [
            'topic' => 'recent_activity',
            'period' => $period,
            'total_matching' => $logs->total(),
            'recent_events' => collect($logs->items())->map(static fn (Activity $activity): array => [
                'id' => (int) $activity->id,
                'module' => $activity->log_name,
                'event' => $activity->event,
                'description' => $activity->description,
                'causer_name' => $activity->causer?->name,
                'created_at' => $activity->created_at?->toISOString(),
            ])->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function summarizeArchive(User $actor): array
    {
        if (! $this->hasPermission($actor, SystemPermission::ARCHIVE_VIEW)) {
            return json_decode($this->permissionDenied(SystemPermission::ARCHIVE_VIEW), true);
        }

        $recentFiles = $this->listFilesAction->execute(FileFilterDTO::fromArray(['per_page' => 10]), $actor);

        return [
            'topic' => 'archive_overview',
            'accessible_files_total' => $recentFiles->total(),
            'recent_files' => collect($recentFiles->items())->map(static fn ($file): array => [
                'id' => (int) $file->id,
                'original_name' => (string) $file->original_name,
                'extension' => $file->extension,
                'status' => (string) $file->status,
                'folder_name' => $file->folder?->name,
                'created_at' => $file->created_at?->toISOString(),
            ])->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function summarizeSecuritySettings(User $actor): array
    {
        if (! $this->hasPermission($actor, SystemPermission::SETTINGS_VIEW)) {
            return json_decode($this->permissionDenied(SystemPermission::SETTINGS_VIEW), true);
        }

        $settings = $this->getSystemSettingsAction->execute();

        return [
            'topic' => 'security_settings',
            'settings' => [
                'password_min_length' => $settings->passwordMinLength,
                'login_max_attempts' => $settings->loginMaxAttempts,
                'login_lockout_minutes' => $settings->loginLockoutMinutes,
            ],
        ];
    }
}
