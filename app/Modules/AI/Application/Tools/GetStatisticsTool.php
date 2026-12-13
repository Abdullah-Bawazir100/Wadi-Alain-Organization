<?php

namespace App\Modules\AI\Application\Tools;

use App\Models\File;
use App\Models\Folder;
use App\Models\User;
use App\Modules\ActivityLogs\Application\Actions\GetActivityLogStatsAction;
use App\Modules\ActivityLogs\Application\Actions\GetWeeklyActivityLogStatsAction;
use App\Modules\ActivityLogs\Application\DTOs\WeeklyActivityStatsFilterDTO;
use App\Modules\Archive\Domain\Services\ArchiveFolderAccessGuard;
use App\Modules\Departments\Application\Actions\GetDepartmentStatsAction;
use App\Modules\Departments\Application\Actions\GetDepartmentsUsersStatsAction;
use App\Modules\Identity\Application\Actions\GetRoleStatsAction;
use App\Modules\Identity\Domain\Enums\SystemPermission;
use App\Modules\Users\Application\Actions\GetUserStatsAction;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Laravel\Ai\Tools\Request;

class GetStatisticsTool extends AbstractReadOnlyTool
{
    private const SCOPES = [
        'overview',
        'users',
        'departments',
        'departments_users',
        'roles',
        'activity_logs',
        'activity_logs_weekly',
        'archive',
    ];

    public function __construct(
        private readonly GetUserStatsAction $getUserStatsAction,
        private readonly GetDepartmentStatsAction $getDepartmentStatsAction,
        private readonly GetDepartmentsUsersStatsAction $getDepartmentsUsersStatsAction,
        private readonly GetRoleStatsAction $getRoleStatsAction,
        private readonly GetActivityLogStatsAction $getActivityLogStatsAction,
        private readonly GetWeeklyActivityLogStatsAction $getWeeklyActivityLogStatsAction,
        private readonly ArchiveFolderAccessGuard $archiveFolderAccessGuard,
    ) {}

    public function name(): string
    {
        return 'get_statistics';
    }

    public function description(): string
    {
        return 'Retrieve real-time system statistics and aggregated metrics for overview, users, departments, departments_users, roles, activity_logs, activity_logs_weekly, or archive. Strictly respects user permissions and department access scope.';
    }

    public function isAvailableFor(User $actor): bool
    {
        return $this->hasPermission($actor, SystemPermission::USERS_VIEW_STATS)
            || $this->hasPermission($actor, SystemPermission::DEPARTMENTS_VIEW_STATS)
            || $this->hasPermission($actor, SystemPermission::ROLES_VIEW)
            || $this->hasPermission($actor, SystemPermission::ACTIVITY_LOGS_VIEW_STATS)
            || $this->hasPermission($actor, SystemPermission::ARCHIVE_VIEW);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'scope' => $schema->string()
                ->enum(self::SCOPES)
                ->description('Statistics scope to retrieve.')
                ->required(),
            'log_name' => $schema->string()
                ->max(60)
                ->description('Optional module log name filter for activity_logs or activity_logs_weekly.'),
            'date' => $schema->string()
                ->max(20)
                ->description('Optional reference date (YYYY-MM-DD) for activity_logs_weekly.'),
            'week_offset' => $schema->integer()
                ->min(0)
                ->max(52)
                ->description('Optional weeks offset (0 = current week) for activity_logs_weekly.'),
            'per_page' => $schema->integer()
                ->min(1)
                ->max(20)
                ->description('Optional page size for departments_users (1-20).'),
        ];
    }

    public function handle(Request $request): string
    {
        return $this->executeSafely(
            $request,
            [
                'scope' => ['required', 'string', Rule::in(self::SCOPES)],
                'log_name' => ['nullable', 'string', 'max:60'],
                'date' => ['nullable', 'string', 'max:20'],
                'week_offset' => ['nullable', 'integer', 'min:0', 'max:52'],
                'per_page' => ['nullable', 'integer', 'min:1', 'max:20'],
            ],
            function (User $actor) use ($request): array {
                $scope = (string) $request->string('scope');
                $logName = isset($request['log_name']) && trim((string) $request['log_name']) !== ''
                    ? trim((string) $request['log_name'])
                    : null;

                return match ($scope) {
                    'overview' => $this->getOverviewStats($actor),
                    'users' => $this->getUsersStats($actor),
                    'departments' => $this->getDepartmentsStats($actor),
                    'departments_users' => $this->getDepartmentsUsersStats($actor, $this->clampPerPage($request['per_page'] ?? null, 15, 20)),
                    'roles' => $this->getRolesStats($actor),
                    'activity_logs' => $this->getActivityStats($actor, $logName),
                    'activity_logs_weekly' => $this->getWeeklyActivityStats($actor, $request, $logName),
                    'archive' => $this->getArchiveStats($actor),
                };
            }
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function getOverviewStats(User $actor): array
    {
        $sections = [];
        $restricted = [];

        if ($this->hasPermission($actor, SystemPermission::USERS_VIEW_STATS)) {
            $stats = $this->getUserStatsAction->execute();
            $sections['users'] = [
                'total' => $stats->total,
                'active' => $stats->active,
                'inactive' => $stats->inactive,
                'super_admins' => $stats->superAdmins,
            ];
        } else {
            $restricted[] = 'users';
        }

        if ($this->hasPermission($actor, SystemPermission::DEPARTMENTS_VIEW_STATS)) {
            $stats = $this->getDepartmentStatsAction->execute();
            $sections['departments'] = [
                'total' => $stats->total,
                'active' => $stats->active,
                'inactive' => $stats->inactive,
            ];
        } else {
            $restricted[] = 'departments';
        }

        if ($this->hasPermission($actor, SystemPermission::ROLES_VIEW)) {
            $stats = $this->getRoleStatsAction->execute();
            $sections['roles'] = [
                'roles_count' => $stats->rolesCount,
                'templates_count' => $stats->templatesCount,
                'custom_roles_count' => $stats->customRolesCount,
            ];
        } else {
            $restricted[] = 'roles';
        }

        if ($this->hasPermission($actor, SystemPermission::ACTIVITY_LOGS_VIEW_STATS)) {
            $stats = $this->getActivityLogStatsAction->execute();
            $sections['activity_logs'] = [
                'total' => $stats->total,
                'today_count' => $stats->todayCount,
                'by_module' => $stats->byModule,
            ];
        } else {
            $restricted[] = 'activity_logs';
        }

        if ($this->hasPermission($actor, SystemPermission::ARCHIVE_VIEW)) {
            $sections['archive'] = $this->computeArchiveStats($actor);
        } else {
            $restricted[] = 'archive';
        }

        return [
            'scope' => 'overview',
            'statistics' => $sections,
            'restricted_sections' => $restricted,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function getUsersStats(User $actor): array
    {
        if (! $this->hasPermission($actor, SystemPermission::USERS_VIEW_STATS)) {
            return json_decode($this->permissionDenied(SystemPermission::USERS_VIEW_STATS), true);
        }

        $stats = $this->getUserStatsAction->execute();

        return [
            'scope' => 'users',
            'statistics' => [
                'total' => $stats->total,
                'active' => $stats->active,
                'inactive' => $stats->inactive,
                'super_admins' => $stats->superAdmins,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function getDepartmentsStats(User $actor): array
    {
        if (! $this->hasPermission($actor, SystemPermission::DEPARTMENTS_VIEW_STATS)) {
            return json_decode($this->permissionDenied(SystemPermission::DEPARTMENTS_VIEW_STATS), true);
        }

        $stats = $this->getDepartmentStatsAction->execute();

        return [
            'scope' => 'departments',
            'statistics' => [
                'total' => $stats->total,
                'active' => $stats->active,
                'inactive' => $stats->inactive,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function getDepartmentsUsersStats(User $actor, int $perPage): array
    {
        if (! $this->hasPermission($actor, SystemPermission::DEPARTMENTS_VIEW_STATS)) {
            return json_decode($this->permissionDenied(SystemPermission::DEPARTMENTS_VIEW_STATS), true);
        }

        $paginator = $this->getDepartmentsUsersStatsAction->execute($perPage);

        return [
            'scope' => 'departments_users',
            'total_departments' => $paginator->total(),
            'departments' => collect($paginator->items())->map(static fn ($dept): array => [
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
    private function getRolesStats(User $actor): array
    {
        if (! $this->hasPermission($actor, SystemPermission::ROLES_VIEW)) {
            return json_decode($this->permissionDenied(SystemPermission::ROLES_VIEW), true);
        }

        $stats = $this->getRoleStatsAction->execute();

        return [
            'scope' => 'roles',
            'statistics' => [
                'roles_count' => $stats->rolesCount,
                'templates_count' => $stats->templatesCount,
                'custom_roles_count' => $stats->customRolesCount,
                'roles' => $stats->roles,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function getActivityStats(User $actor, ?string $logName): array
    {
        if (! $this->hasPermission($actor, SystemPermission::ACTIVITY_LOGS_VIEW_STATS)) {
            return json_decode($this->permissionDenied(SystemPermission::ACTIVITY_LOGS_VIEW_STATS), true);
        }

        $stats = $this->getActivityLogStatsAction->execute($logName);

        return [
            'scope' => 'activity_logs',
            'statistics' => [
                'total' => $stats->total,
                'today_count' => $stats->todayCount,
                'by_module' => $stats->byModule,
                'by_event' => $stats->byEvent,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function getWeeklyActivityStats(User $actor, Request $request, ?string $logName): array
    {
        if (! $this->hasPermission($actor, SystemPermission::ACTIVITY_LOGS_VIEW_STATS)) {
            return json_decode($this->permissionDenied(SystemPermission::ACTIVITY_LOGS_VIEW_STATS), true);
        }

        $dto = WeeklyActivityStatsFilterDTO::fromArray([
            'log_name' => $logName,
            'date' => $request['date'] ?? null,
            'week_offset' => $request['week_offset'] ?? 0,
        ]);

        $stats = $this->getWeeklyActivityLogStatsAction->execute($dto);

        return [
            'scope' => 'activity_logs_weekly',
            'statistics' => [
                'week_start' => $stats->weekStart,
                'week_end' => $stats->weekEnd,
                'week_total' => $stats->weekTotal,
                'days' => array_map(static fn ($day): array => [
                    'day' => $day->day,
                    'date' => $day->date,
                    'created' => $day->created,
                    'updated' => $day->updated,
                    'deleted' => $day->deleted,
                    'activated' => $day->activated,
                    'deactivated' => $day->deactivated,
                    'total' => $day->total,
                ], $stats->days),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function getArchiveStats(User $actor): array
    {
        if (! $this->hasPermission($actor, SystemPermission::ARCHIVE_VIEW)) {
            return json_decode($this->permissionDenied(SystemPermission::ARCHIVE_VIEW), true);
        }

        return [
            'scope' => 'archive',
            'statistics' => $this->computeArchiveStats($actor),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function computeArchiveStats(User $actor): array
    {
        $accessibleDeptIds = $this->archiveFolderAccessGuard->accessibleDepartmentIds($actor);

        $foldersQuery = Folder::query()
            ->when(
                $accessibleDeptIds !== null,
                static fn (Builder $query) => $query->where(
                    static fn (Builder $scope) => $scope->whereNull('department_id')
                        ->orWhereIn('department_id', $accessibleDeptIds)
                )
            );

        $filesQuery = File::query()
            ->when(
                $accessibleDeptIds !== null,
                static fn (Builder $query) => $query->whereHas(
                    'folder',
                    static fn (Builder $folderQuery) => $folderQuery->where(
                        static fn (Builder $scope) => $scope->whereNull('department_id')
                            ->orWhereIn('department_id', $accessibleDeptIds)
                    )
                )
            );

        return [
            'folders_count' => (clone $foldersQuery)->count(),
            'files_count' => (clone $filesQuery)->count(),
            'uploaded_files_count' => (clone $filesQuery)->where('status', File::STATUS_UPLOADED)->count(),
            'total_size_bytes' => (int) ((clone $filesQuery)->where('status', File::STATUS_UPLOADED)->sum('size') ?? 0),
        ];
    }
}
