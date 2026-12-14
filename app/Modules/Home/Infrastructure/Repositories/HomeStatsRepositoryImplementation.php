<?php

namespace App\Modules\Home\Infrastructure\Repositories;

use App\Models\Department;
use App\Models\File;
use App\Models\Folder;
use App\Models\User;
use App\Modules\Home\Application\DTOs\HomeActivityDayStatDTO;
use App\Modules\Home\Application\DTOs\HomeActivityWeeklyStatsDTO;
use App\Modules\Home\Application\DTOs\HomeArchiveFilesStatsDTO;
use App\Modules\Home\Application\DTOs\HomeDepartmentStatsDTO;
use App\Modules\Home\Application\DTOs\HomeOverviewStatsDTO;
use App\Modules\Home\Application\DTOs\HomeRecentActivityDTO;
use App\Modules\Home\Application\DTOs\HomeRolesStatsDTO;
use App\Modules\Home\Application\DTOs\HomeRoleStatsDTO;
use App\Modules\Home\Application\DTOs\HomeUsersComparingDTO;
use App\Modules\Home\Domain\Repositories\HomeStatsRepositoryInterface;
use App\Shared\ActivityLog\Enums\ActivityEvent;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

/**
 * Eloquent aggregate repository for Home dashboard overview statistics.
 */
class HomeStatsRepositoryImplementation implements HomeStatsRepositoryInterface
{
    /**
     * @var list<string>
     */
    private const IMAGE_EXTENSIONS = [
        'jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'bmp', 'ico', 'heic', 'heif', 'tif', 'tiff',
    ];

    /**
     * @var list<string>
     */
    private const DOCUMENT_EXTENSIONS = [
        'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'csv', 'txt', 'md', 'rtf', 'odt', 'ods', 'odp',
    ];

    /**
     * Ordered Saturday-to-Friday week matching ActivityLogs weekly reporting.
     *
     * @var array<int, string>
     */
    private const ARABIC_WEEK_DAYS = [
        0 => 'السبت',
        1 => 'الأحد',
        2 => 'الاثنين',
        3 => 'الثلاثاء',
        4 => 'الأربعاء',
        5 => 'الخميس',
        6 => 'الجمعة',
    ];

    public function getOverviewStats(): HomeOverviewStatsDTO
    {
        $filesInArchive = $this->aggregateArchivedFilesStats();
        $activitylogWeeklyStats = $this->aggregateWeeklyActivityStats();
        $usersStats = $this->aggregateUsersStats();
        $departmentsStats = $this->aggregateDepartmentsStats();
        $rolesStats = $this->aggregateRolesStats();
        $recentActivities = $this->aggregateRecentActivities();

        // Exclude the system root archive container (parent_id IS NULL); SoftDeletes excludes trashed folders automatically.
        $foldersCount = Folder::query()
            ->whereNotNull('parent_id')
            ->count();

        return new HomeOverviewStatsDTO(
            archivedFilesCount: $filesInArchive->totalFiles,
            foldersCount: $foldersCount,
            activeDepartmentsCount: $departmentsStats['active_count'],
            activeUsersCount: $usersStats['total'],
            filesInArchive: $filesInArchive,
            activitylogWeeklyStats: $activitylogWeeklyStats,
            usersComparing: $usersStats['comparing'],
            departments: $departmentsStats['items'],
            rolesStats: $rolesStats,
            recentActivities: $recentActivities,
        );
    }

    /**
     * Aggregate active/inactive status, user counts, and archived file counts per department.
     *
     * @return array{active_count: int, items: list<HomeDepartmentStatsDTO>}
     */
    private function aggregateDepartmentsStats(): array
    {
        $departments = Department::query()
            ->select(['id', 'name', 'is_active'])
            ->orderByDesc('is_active')
            ->orderBy('id')
            ->get();

        if ($departments->isEmpty()) {
            return [
                'active_count' => 0,
                'items' => [],
            ];
        }

        $usersCountByDepartment = [];

        foreach (DB::table('departments_users')
            ->selectRaw('department_id, COUNT(*) as users_count')
            ->groupBy('department_id')
            ->get() as $row) {
            $usersCountByDepartment[(int) $row->department_id] = (int) $row->users_count;
        }

        $filesCountByDepartment = [];

        foreach (DB::table('files')
            ->join('folders', 'folders.id', '=', 'files.folder_id')
            ->whereNull('files.deleted_at')
            ->whereNull('folders.deleted_at')
            ->where('files.status', File::STATUS_UPLOADED)
            ->whereNotNull('folders.department_id')
            ->selectRaw('folders.department_id, COUNT(*) as files_count')
            ->groupBy('folders.department_id')
            ->get() as $row) {
            $filesCountByDepartment[(int) $row->department_id] = (int) $row->files_count;
        }

        $activeCount = 0;
        $items = [];

        foreach ($departments as $department) {
            $departmentId = (int) $department->id;
            $isActive = (bool) $department->is_active;

            if ($isActive) {
                $activeCount++;
            }

            $items[] = new HomeDepartmentStatsDTO(
                id: $departmentId,
                name: (string) $department->name,
                isActive: $isActive,
                usersCount: $usersCountByDepartment[$departmentId] ?? 0,
                filesCount: $filesCountByDepartment[$departmentId] ?? 0,
            );
        }

        return [
            'active_count' => $activeCount,
            'items' => $items,
        ];
    }

    /**
     * Aggregate total, active, and inactive system users in a single query.
     *
     * @return array{total: int, comparing: HomeUsersComparingDTO}
     */
    private function aggregateUsersStats(): array
    {
        /** @var object{total_users: int|string|null, active_users: int|string|null, inactive_users: int|string|null}|null $row */
        $row = User::query()
            ->selectRaw('
                COUNT(*) as total_users,
                COALESCE(SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END), 0) as active_users,
                COALESCE(SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END), 0) as inactive_users
            ')
            ->first();

        return [
            'total' => (int) ($row->total_users ?? 0),
            'comparing' => new HomeUsersComparingDTO(
                activeUsers: (int) ($row->active_users ?? 0),
                inactiveUsers: (int) ($row->inactive_users ?? 0),
            ),
        ];
    }

    private function aggregateArchivedFilesStats(): HomeArchiveFilesStatsDTO
    {
        $extSql = "LOWER(COALESCE(extension, ''))";
        $mimeSql = "LOWER(COALESCE(mime_type, ''))";

        $imageExtList = $this->buildExtensionInList(self::IMAGE_EXTENSIONS);
        $docExtList = $this->buildExtensionInList(self::DOCUMENT_EXTENSIONS);

        $isImage = "({$extSql} IN ({$imageExtList}) OR {$mimeSql} LIKE 'image/%')";
        $isDocument = "({$extSql} IN ({$docExtList}) OR {$mimeSql} = 'application/pdf' OR {$mimeSql} LIKE '%msword%' OR {$mimeSql} LIKE '%wordprocessingml%' OR {$mimeSql} LIKE '%spreadsheet%' OR {$mimeSql} LIKE '%excel%' OR {$mimeSql} LIKE '%presentation%' OR {$mimeSql} LIKE '%powerpoint%' OR {$mimeSql} LIKE 'text/%')";

        /** @var object{total_files: int|string|null, images_count: int|string|null, files_count: int|string|null}|null $row */
        $row = File::query()
            ->where('status', File::STATUS_UPLOADED)
            ->selectRaw("
                COUNT(*) as total_files,
                COALESCE(SUM(CASE WHEN {$isImage} THEN 1 ELSE 0 END), 0) as images_count,
                COALESCE(SUM(CASE WHEN NOT {$isImage} AND {$isDocument} THEN 1 ELSE 0 END), 0) as files_count
            ")
            ->first();

        $totalFiles = (int) ($row->total_files ?? 0);
        $images = (int) ($row->images_count ?? 0);
        $files = (int) ($row->files_count ?? 0);
        $otherFiles = max(0, $totalFiles - ($images + $files));

        return new HomeArchiveFilesStatsDTO(
            totalFiles: $totalFiles,
            files: $files,
            images: $images,
            otherFiles: $otherFiles,
        );
    }

    /**
     * Include both bare and dot-prefixed lowercase extensions for SQLite/MySQL portability.
     *
     * @param  list<string>  $extensions
     */
    private function buildExtensionInList(array $extensions): string
    {
        $quoted = [];

        foreach ($extensions as $extension) {
            $clean = strtolower(ltrim($extension, '.'));
            $quoted[] = "'{$clean}'";
            $quoted[] = "'.{$clean}'";
        }

        return implode(', ', $quoted);
    }

    /**
     * Aggregate all current-week activity_log entries by day (Saturday through Friday).
     */
    private function aggregateWeeklyActivityStats(): HomeActivityWeeklyStatsDTO
    {
        $now = CarbonImmutable::now();
        $dayOffset = ($now->dayOfWeek - CarbonInterface::SATURDAY + 7) % 7;
        $weekStart = $now->subDays($dayOffset)->startOfDay();
        $weekEnd = $weekStart->addDays(6)->endOfDay();

        $rows = Activity::query()
            ->selectRaw('DATE(created_at) as log_date, COUNT(*) as operations_count')
            ->whereBetween('created_at', [$weekStart, $weekEnd])
            ->groupByRaw('DATE(created_at)')
            ->get();

        $countsByDate = [];

        foreach ($rows as $row) {
            $dateKey = (string) ($row->getAttribute('log_date') ?? '');

            if ($dateKey !== '') {
                $countsByDate[$dateKey] = (int) ($row->getAttribute('operations_count') ?? 0);
            }
        }

        $days = [];
        $weekTotal = 0;

        foreach (self::ARABIC_WEEK_DAYS as $offset => $arabicDay) {
            $dateKey = $weekStart->addDays($offset)->toDateString();
            $dayTotal = $countsByDate[$dateKey] ?? 0;

            $days[] = new HomeActivityDayStatDTO(
                day: $arabicDay,
                date: $dateKey,
                total: $dayTotal,
            );

            $weekTotal += $dayTotal;
        }

        return new HomeActivityWeeklyStatsDTO(
            weekStart: $weekStart->toDateString(),
            weekEnd: $weekEnd->toDateString(),
            weekTotal: $weekTotal,
            days: $days,
        );
    }

    /**
     * Aggregate total roles (templates + custom), total permissions, and per-role user/permission counts.
     */
    private function aggregateRolesStats(): HomeRolesStatsDTO
    {
        $guard = 'sanctum';
        $rolesTable = (string) config('permission.table_names.roles', 'roles');
        $permissionsTable = (string) config('permission.table_names.permissions', 'permissions');
        $modelHasRolesTable = (string) config('permission.table_names.model_has_roles', 'model_has_roles');
        $roleHasPermissionsTable = (string) config('permission.table_names.role_has_permissions', 'role_has_permissions');
        $pivotRole = (string) (config('permission.column_names.role_pivot_key') ?: 'role_id');

        $permissionsCount = (int) DB::table($permissionsTable)
            ->where('guard_name', $guard)
            ->count();

        $roles = DB::table($rolesTable)
            ->where('guard_name', $guard)
            ->select(['id', 'name', 'label', 'is_template'])
            ->orderBy('id')
            ->get();

        if ($roles->isEmpty()) {
            return new HomeRolesStatsDTO(
                permissionsCount: $permissionsCount,
            );
        }

        $usersCountByRole = [];

        foreach (DB::table($modelHasRolesTable)
            ->where('model_type', (new User)->getMorphClass())
            ->selectRaw("{$pivotRole} as role_id, COUNT(*) as users_count")
            ->groupBy($pivotRole)
            ->get() as $row) {
            $usersCountByRole[(int) $row->role_id] = (int) $row->users_count;
        }

        $permissionsCountByRole = [];

        foreach (DB::table($roleHasPermissionsTable)
            ->selectRaw("{$pivotRole} as role_id, COUNT(*) as permissions_count")
            ->groupBy($pivotRole)
            ->get() as $row) {
            $permissionsCountByRole[(int) $row->role_id] = (int) $row->permissions_count;
        }

        $templatesCount = 0;
        $customRolesCount = 0;
        $items = [];

        foreach ($roles as $role) {
            $roleId = (int) $role->id;
            $isTemplate = (bool) ($role->is_template ?? true);

            if ($isTemplate) {
                $templatesCount++;
            } else {
                $customRolesCount++;
            }

            $items[] = new HomeRoleStatsDTO(
                id: $roleId,
                name: (string) $role->name,
                label: (string) ($role->label ?: $role->name),
                isTemplate: $isTemplate,
                usersCount: $usersCountByRole[$roleId] ?? 0,
                permissionsCount: $permissionsCountByRole[$roleId] ?? 0,
            );
        }

        usort(
            $items,
            static fn (HomeRoleStatsDTO $a, HomeRoleStatsDTO $b): int => [$b->usersCount, $a->id] <=> [$a->usersCount, $b->id]
        );

        return new HomeRolesStatsDTO(
            rolesCount: count($items),
            templatesCount: $templatesCount,
            customRolesCount: $customRolesCount,
            permissionsCount: $permissionsCount,
            roles: $items,
        );
    }

    /**
     * Fetch the latest 3 activity_log entries with full details matching ActivityLogResource.
     *
     * @return list<HomeRecentActivityDTO>
     */
    private function aggregateRecentActivities(): array
    {
        return Activity::query()
            ->with(['causer'])
            ->latest('id')
            ->limit(3)
            ->get()
            ->map(static function (Activity $activity): HomeRecentActivityDTO {
                $changes = $activity->attribute_changes?->toArray();
                $properties = $activity->properties?->toArray();
                $causer = $activity->causer;
                $causerName = $causer instanceof User
                    ? (string) $causer->name
                    : (isset($causer->name) ? (string) $causer->name : null);

                return new HomeRecentActivityDTO(
                    id: (int) $activity->id,
                    module: $activity->log_name,
                    event: ActivityEvent::labelFor($activity->event),
                    description: (string) $activity->description,
                    subject: $activity->subject_type !== null ? [
                        'type' => class_basename($activity->subject_type),
                        'id' => $activity->subject_id,
                    ] : null,
                    causer: $activity->causer_type !== null ? [
                        'type' => class_basename($activity->causer_type),
                        'id' => $activity->causer_id,
                        'name' => $causerName,
                    ] : null,
                    changes: ! empty($changes) ? $changes : null,
                    properties: ! empty($properties) ? $properties : null,
                    createdAt: $activity->created_at?->toISOString(),
                    timeAgo: $activity->created_at?->copy()->locale('ar')->diffForHumans(),
                );
            })
            ->values()
            ->all();
    }
}
