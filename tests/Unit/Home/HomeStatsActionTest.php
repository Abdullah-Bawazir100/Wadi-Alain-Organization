<?php

namespace Tests\Unit\Home;

use App\Modules\Home\Application\Actions\GetHomeOverviewStatsAction;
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
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\TestCase;

class HomeStatsActionTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    public function test_home_overview_stats_dto_serializes_expected_snake_case_keys(): void
    {
        $filesInArchive = new HomeArchiveFilesStatsDTO(
            totalFiles: 148,
            files: 82,
            images: 51,
            otherFiles: 15,
        );

        $weeklyStats = new HomeActivityWeeklyStatsDTO(
            weekStart: '2026-12-12',
            weekEnd: '2026-12-18',
            weekTotal: 25,
            days: [
                new HomeActivityDayStatDTO(day: 'السبت', date: '2026-12-12', total: 10),
                new HomeActivityDayStatDTO(day: 'الأحد', date: '2026-12-13', total: 15),
                new HomeActivityDayStatDTO(day: 'الاثنين', date: '2026-12-14', total: 0),
                new HomeActivityDayStatDTO(day: 'الثلاثاء', date: '2026-12-15', total: 0),
                new HomeActivityDayStatDTO(day: 'الأربعاء', date: '2026-12-16', total: 0),
                new HomeActivityDayStatDTO(day: 'الخميس', date: '2026-12-17', total: 0),
                new HomeActivityDayStatDTO(day: 'الجمعة', date: '2026-12-18', total: 0),
            ],
        );

        $usersComparing = new HomeUsersComparingDTO(
            activeUsers: 28,
            inactiveUsers: 6,
        );

        $departments = [
            new HomeDepartmentStatsDTO(
                id: 1,
                name: 'قسم التعليم والتنمية',
                isActive: true,
                usersCount: 12,
                filesCount: 48,
            ),
            new HomeDepartmentStatsDTO(
                id: 2,
                name: 'قسم الأرشيف القديم',
                isActive: false,
                usersCount: 3,
                filesCount: 0,
            ),
        ];

        $rolesStats = new HomeRolesStatsDTO(
            rolesCount: 2,
            templatesCount: 1,
            customRolesCount: 1,
            permissionsCount: 48,
            roles: [
                new HomeRoleStatsDTO(
                    id: 1,
                    name: 'super_admin',
                    label: 'مدير النظام',
                    isTemplate: true,
                    usersCount: 2,
                    permissionsCount: 48,
                ),
                new HomeRoleStatsDTO(
                    id: 4,
                    name: 'custom-emp',
                    label: 'دور مخصص لموظف',
                    isTemplate: false,
                    usersCount: 1,
                    permissionsCount: 5,
                ),
            ],
        );

        $recentActivities = [
            new HomeRecentActivityDTO(
                id: 99,
                module: 'departments',
                event: 'تحديث',
                description: 'تم تحديث القسم (المالية).',
                subject: ['type' => 'Department', 'id' => 3],
                causer: ['type' => 'User', 'id' => 1, 'name' => 'مدير النظام'],
                changes: ['old' => ['name' => 'مالية'], 'attributes' => ['name' => 'المالية']],
                properties: ['ip' => '127.0.0.1'],
                createdAt: '2026-12-14T15:00:00.000000Z',
                timeAgo: 'منذ دقيقة',
            ),
        ];

        $dto = new HomeOverviewStatsDTO(
            archivedFilesCount: 148,
            foldersCount: 27,
            activeDepartmentsCount: 6,
            activeUsersCount: 34,
            filesInArchive: $filesInArchive,
            activitylogWeeklyStats: $weeklyStats,
            usersComparing: $usersComparing,
            departments: $departments,
            rolesStats: $rolesStats,
            recentActivities: $recentActivities,
        );

        $this->assertSame([
            'archived_files_count' => 148,
            'folders_count' => 27,
            'active_departments_count' => 6,
            'users_count' => 34,
            'files_in_archive' => [
                'total_files' => 148,
                'files' => 82,
                'images' => 51,
                'other_files' => 15,
            ],
            'activitylog_weekly_stats' => [
                'week_start' => '2026-12-12',
                'week_end' => '2026-12-18',
                'week_total' => 25,
                'days' => [
                    ['day' => 'السبت', 'date' => '2026-12-12', 'total' => 10],
                    ['day' => 'الأحد', 'date' => '2026-12-13', 'total' => 15],
                    ['day' => 'الاثنين', 'date' => '2026-12-14', 'total' => 0],
                    ['day' => 'الثلاثاء', 'date' => '2026-12-15', 'total' => 0],
                    ['day' => 'الأربعاء', 'date' => '2026-12-16', 'total' => 0],
                    ['day' => 'الخميس', 'date' => '2026-12-17', 'total' => 0],
                    ['day' => 'الجمعة', 'date' => '2026-12-18', 'total' => 0],
                ],
            ],
            'users_comparing' => [
                'active_users' => 28,
                'inactive_users' => 6,
            ],
            'departments' => [
                [
                    'id' => 1,
                    'name' => 'قسم التعليم والتنمية',
                    'is_active' => true,
                    'users_count' => 12,
                    'files_count' => 48,
                ],
                [
                    'id' => 2,
                    'name' => 'قسم الأرشيف القديم',
                    'is_active' => false,
                    'users_count' => 3,
                    'files_count' => 0,
                ],
            ],
            'roles_stats' => [
                'roles_count' => 2,
                'templates_count' => 1,
                'custom_roles_count' => 1,
                'permissions_count' => 48,
                'roles' => [
                    [
                        'id' => 1,
                        'name' => 'super_admin',
                        'label' => 'مدير النظام',
                        'is_template' => true,
                        'users_count' => 2,
                        'permissions_count' => 48,
                    ],
                    [
                        'id' => 4,
                        'name' => 'custom-emp',
                        'label' => 'دور مخصص لموظف',
                        'is_template' => false,
                        'users_count' => 1,
                        'permissions_count' => 5,
                    ],
                ],
            ],
            'recent_activities' => [
                [
                    'id' => 99,
                    'module' => 'departments',
                    'event' => 'تحديث',
                    'description' => 'تم تحديث القسم (المالية).',
                    'subject' => ['type' => 'Department', 'id' => 3],
                    'causer' => ['type' => 'User', 'id' => 1, 'name' => 'مدير النظام'],
                    'changes' => ['old' => ['name' => 'مالية'], 'attributes' => ['name' => 'المالية']],
                    'properties' => ['ip' => '127.0.0.1'],
                    'created_at' => '2026-12-14T15:00:00.000000Z',
                    'time_ago' => 'منذ دقيقة',
                ],
            ],
        ], $dto->toArray());
    }

    public function test_home_recent_activity_dto_defaults_nullable_fields_to_null(): void
    {
        $dto = new HomeRecentActivityDTO(
            id: 1,
            module: 'auth',
            event: 'تسجيل دخول',
            description: 'تم تسجيل الدخول بنجاح.',
        );

        $this->assertSame([
            'id' => 1,
            'module' => 'auth',
            'event' => 'تسجيل دخول',
            'description' => 'تم تسجيل الدخول بنجاح.',
            'subject' => null,
            'causer' => null,
            'changes' => null,
            'properties' => null,
            'created_at' => null,
            'time_ago' => null,
        ], $dto->toArray());
    }

    public function test_home_roles_stats_dto_defaults_cleanly(): void
    {
        $dto = new HomeRolesStatsDTO;

        $this->assertSame([
            'roles_count' => 0,
            'templates_count' => 0,
            'custom_roles_count' => 0,
            'permissions_count' => 0,
            'roles' => [],
        ], $dto->toArray());
    }

    public function test_home_department_stats_dto_defaults_cleanly(): void
    {
        $dto = new HomeDepartmentStatsDTO(
            id: 5,
            name: 'قسم المالية',
            isActive: true,
        );

        $this->assertSame([
            'id' => 5,
            'name' => 'قسم المالية',
            'is_active' => true,
            'users_count' => 0,
            'files_count' => 0,
        ], $dto->toArray());
    }

    public function test_home_users_comparing_dto_defaults_cleanly(): void
    {
        $dto = new HomeUsersComparingDTO;

        $this->assertSame([
            'active_users' => 0,
            'inactive_users' => 0,
        ], $dto->toArray());
    }

    public function test_home_activity_weekly_stats_dto_defaults_cleanly(): void
    {
        $dto = new HomeActivityWeeklyStatsDTO;

        $this->assertSame([
            'week_start' => '',
            'week_end' => '',
            'week_total' => 0,
            'days' => [],
        ], $dto->toArray());
    }

    public function test_get_home_overview_stats_action_delegates_to_repository(): void
    {
        $expected = new HomeOverviewStatsDTO(
            archivedFilesCount: 10,
            foldersCount: 4,
            activeDepartmentsCount: 3,
            activeUsersCount: 8,
            filesInArchive: new HomeArchiveFilesStatsDTO(totalFiles: 10, files: 5, images: 3, otherFiles: 2),
        );

        $repository = Mockery::mock(HomeStatsRepositoryInterface::class);
        $repository->shouldReceive('getOverviewStats')->once()->andReturn($expected);

        $action = new GetHomeOverviewStatsAction($repository);

        $this->assertSame($expected, $action->execute());
    }
}
