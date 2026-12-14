<?php

namespace App\Modules\Home\Application\DTOs;

/**
 * Immutable overview statistics payload for the Home module.
 */
final readonly class HomeOverviewStatsDTO
{
    public function __construct(
        public int $archivedFilesCount,
        public int $foldersCount,
        public int $activeDepartmentsCount,
        public int $activeUsersCount,
        public HomeArchiveFilesStatsDTO $filesInArchive = new HomeArchiveFilesStatsDTO,
        public HomeActivityWeeklyStatsDTO $activitylogWeeklyStats = new HomeActivityWeeklyStatsDTO,
        public HomeUsersComparingDTO $usersComparing = new HomeUsersComparingDTO,
        /** @var list<HomeDepartmentStatsDTO> */
        public array $departments = [],
        public HomeRolesStatsDTO $rolesStats = new HomeRolesStatsDTO,
        /** @var list<HomeRecentActivityDTO> */
        public array $recentActivities = [],
    ) {}

    /**
     * @return array{
     *     archived_files_count: int,
     *     folders_count: int,
     *     active_departments_count: int,
     *     users_count: int,
     *     files_in_archive: array{
     *         total_files: int,
     *         files: int,
     *         images: int,
     *         other_files: int
     *     },
     *     activitylog_weekly_stats: array{
     *         week_start: string,
     *         week_end: string,
     *         week_total: int,
     *         days: list<array{day: string, date: string, total: int}>
     *     },
     *     users_comparing: array{
     *         active_users: int,
     *         inactive_users: int
     *     },
     *     departments: list<array{
     *         id: int,
     *         name: string,
     *         is_active: bool,
     *         users_count: int,
     *         files_count: int
     *     }>,
     *     roles_stats: array{
     *         roles_count: int,
     *         templates_count: int,
     *         custom_roles_count: int,
     *         permissions_count: int,
     *         roles: list<array{
     *             id: int,
     *             name: string,
     *             label: string,
     *             is_template: bool,
     *             users_count: int,
     *             permissions_count: int
     *         }>
     *     },
     *     recent_activities: list<array{
     *         id: int,
     *         module: string|null,
     *         event: string|null,
     *         description: string,
     *         subject: array{type: string, id: int|string|null}|null,
     *         causer: array{type: string, id: int|string|null, name: string|null}|null,
     *         changes: array<string, mixed>|null,
     *         properties: array<string, mixed>|null,
     *         created_at: string|null,
     *         time_ago: string|null
     *     }>
     * }
     */
    public function toArray(): array
    {
        return [
            'archived_files_count' => $this->archivedFilesCount,
            'folders_count' => $this->foldersCount,
            'active_departments_count' => $this->activeDepartmentsCount,
            'users_count' => $this->activeUsersCount,
            'files_in_archive' => $this->filesInArchive->toArray(),
            'activitylog_weekly_stats' => $this->activitylogWeeklyStats->toArray(),
            'users_comparing' => $this->usersComparing->toArray(),
            'departments' => array_map(
                static fn (HomeDepartmentStatsDTO $department): array => $department->toArray(),
                $this->departments,
            ),
            'roles_stats' => $this->rolesStats->toArray(),
            'recent_activities' => array_map(
                static fn (HomeRecentActivityDTO $activity): array => $activity->toArray(),
                $this->recentActivities,
            ),
        ];
    }
}
