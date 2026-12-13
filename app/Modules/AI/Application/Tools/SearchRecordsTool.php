<?php

namespace App\Modules\AI\Application\Tools;

use App\Models\Department;
use App\Models\File;
use App\Models\Folder;
use App\Models\User;
use App\Models\UserAttachment;
use App\Modules\ActivityLogs\Application\Actions\GetActivityLogsAction;
use App\Modules\ActivityLogs\Application\DTOs\ActivityLogFilterDTO;
use App\Modules\Archive\Application\Actions\ListFilesAction;
use App\Modules\Archive\Application\Actions\ListFoldersAction;
use App\Modules\Archive\Application\DTOs\FileFilterDTO;
use App\Modules\Archive\Application\DTOs\FolderFilterDTO;
use App\Modules\Archive\Domain\Services\ArchiveFolderAccessGuard;
use App\Modules\Departments\Application\Actions\GetDepartmentsAction;
use App\Modules\Departments\Application\DTOs\DepartmentFilterDTO;
use App\Modules\Identity\Application\Actions\GetRolesAction;
use App\Modules\Identity\Application\DTOs\RoleFilterDTO;
use App\Modules\Identity\Domain\Enums\SystemPermission;
use App\Modules\Users\Application\Actions\GetAllUserAttachmentsAction;
use App\Modules\Users\Application\Actions\GetUsersAction;
use App\Modules\Users\Application\DTOs\UserFilterDTO;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Ai\Tools\Request;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

class SearchRecordsTool extends AbstractReadOnlyTool
{
    private const MODULES = [
        'users',
        'departments',
        'roles',
        'activity_logs',
        'user_attachments',
        'archive_folders',
        'archive_files',
    ];

    public function __construct(
        private readonly GetUsersAction $getUsersAction,
        private readonly GetDepartmentsAction $getDepartmentsAction,
        private readonly GetRolesAction $getRolesAction,
        private readonly GetActivityLogsAction $getActivityLogsAction,
        private readonly GetAllUserAttachmentsAction $getAllUserAttachmentsAction,
        private readonly ListFoldersAction $listFoldersAction,
        private readonly ListFilesAction $listFilesAction,
        private readonly ArchiveFolderAccessGuard $archiveFolderAccessGuard,
    ) {}

    public function name(): string
    {
        return 'search_records';
    }

    public function description(): string
    {
        return 'Search and list read-only records from an authorized system module (users, departments, roles, activity_logs, user_attachments, archive_folders, archive_files). Enforces current user permissions and department access scope.';
    }

    public function isAvailableFor(User $actor): bool
    {
        return $this->hasPermission($actor, SystemPermission::USERS_VIEW)
            || $this->hasPermission($actor, SystemPermission::DEPARTMENTS_VIEW)
            || $this->hasPermission($actor, SystemPermission::ROLES_VIEW)
            || $this->hasPermission($actor, SystemPermission::ACTIVITY_LOGS_VIEW)
            || $this->hasPermission($actor, SystemPermission::USER_ATTACHMENTS_VIEW)
            || $this->hasPermission($actor, SystemPermission::ARCHIVE_VIEW);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'module' => $schema->string()
                ->enum(self::MODULES)
                ->description('Target system module to search.')
                ->required(),
            'search' => $schema->string()
                ->max(100)
                ->description('Optional search keyword.'),
            'status' => $schema->string()
                ->enum(['all', 'active', 'inactive', 'pending', 'uploading', 'uploaded', 'failed'])
                ->description('Optional status filter (active/inactive for users & departments; pending/uploading/uploaded/failed for archive_files).'),
            'department_id' => $schema->integer()
                ->min(1)
                ->description('Optional department ID filter.'),
            'folder_id' => $schema->integer()
                ->min(1)
                ->description('Optional archive folder ID filter (parent_id for folders or folder_id for files).'),
            'user_id' => $schema->integer()
                ->min(1)
                ->description('Optional user ID filter (e.g. for user_attachments or activity_logs causer_id).'),
            'log_name' => $schema->string()
                ->max(60)
                ->description('Optional activity log module name filter (e.g. users, departments, auth).'),
            'event' => $schema->string()
                ->max(60)
                ->description('Optional activity log event filter (created, updated, deleted, activated, deactivated).'),
            'period' => $schema->string()
                ->enum(['all', 'today', 'week', 'month'])
                ->description('Optional time period filter for activity_logs.'),
            'extension' => $schema->string()
                ->max(20)
                ->description('Optional file extension filter for archive_files (e.g. pdf, docx, txt).'),
            'per_page' => $schema->integer()
                ->min(1)
                ->max(20)
                ->description('Maximum records to return (1-20, default 10).'),
        ];
    }

    public function handle(Request $request): string
    {
        return $this->executeSafely(
            $request,
            [
                'module' => ['required', 'string', Rule::in(self::MODULES)],
                'search' => ['nullable', 'string', 'max:100'],
                'status' => ['nullable', 'string', Rule::in(['all', 'active', 'inactive', 'pending', 'uploading', 'uploaded', 'failed'])],
                'department_id' => ['nullable', 'integer', 'min:1'],
                'folder_id' => ['nullable', 'integer', 'min:1'],
                'user_id' => ['nullable', 'integer', 'min:1'],
                'log_name' => ['nullable', 'string', 'max:60'],
                'event' => ['nullable', 'string', 'max:60'],
                'period' => ['nullable', 'string', Rule::in(['all', 'today', 'week', 'month'])],
                'extension' => ['nullable', 'string', 'max:20'],
                'per_page' => ['nullable', 'integer', 'min:1', 'max:20'],
            ],
            function (User $actor) use ($request): array {
                $module = (string) $request->string('module');
                $perPage = $this->clampPerPage($request['per_page'] ?? null, 10, 20);
                $search = isset($request['search']) && trim((string) $request['search']) !== ''
                    ? trim((string) $request['search'])
                    : null;

                return match ($module) {
                    'users' => $this->searchUsers($actor, $request, $search, $perPage),
                    'departments' => $this->searchDepartments($actor, $request, $search, $perPage),
                    'roles' => $this->searchRoles($actor, $search, $perPage),
                    'activity_logs' => $this->searchActivityLogs($actor, $request, $search, $perPage),
                    'user_attachments' => $this->searchUserAttachments($actor, $request, $search, $perPage),
                    'archive_folders' => $this->searchArchiveFolders($actor, $request, $search, $perPage),
                    'archive_files' => $this->searchArchiveFiles($actor, $request, $search, $perPage),
                };
            }
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function searchUsers(User $actor, Request $request, ?string $search, int $perPage): array
    {
        if (! $this->hasPermission($actor, SystemPermission::USERS_VIEW)) {
            return json_decode($this->permissionDenied(SystemPermission::USERS_VIEW), true);
        }

        $status = in_array($request['status'] ?? null, ['all', 'active', 'inactive'], true)
            ? (string) $request['status']
            : UserFilterDTO::STATUS_ALL;

        $paginator = $this->getUsersAction->execute(UserFilterDTO::fromArray([
            'status' => $status,
            'department_id' => $request['department_id'] ?? null,
            'search' => $search,
            'per_page' => $perPage,
        ]));

        return [
            'module' => 'users',
            'total' => $paginator->total(),
            'records' => collect($paginator->items())->map(static fn (User $user): array => [
                'id' => (int) $user->id,
                'name' => (string) $user->name,
                'user_name' => (string) $user->user_name,
                'email' => (string) $user->email,
                'phone' => $user->phone,
                'is_active' => (bool) $user->is_active,
                'departments' => $user->departments->map(static fn (Department $dept): array => [
                    'id' => (int) $dept->id,
                    'name' => (string) $dept->name,
                    'is_active' => (bool) $dept->is_active,
                ])->values()->all(),
                'roles' => $user->roles->pluck('label')->filter()->values()->all()
                    ?: $user->roles->pluck('name')->values()->all(),
                'last_login_at' => $user->last_login_at?->toISOString(),
            ])->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function searchDepartments(User $actor, Request $request, ?string $search, int $perPage): array
    {
        if (! $this->hasPermission($actor, SystemPermission::DEPARTMENTS_VIEW)) {
            return json_decode($this->permissionDenied(SystemPermission::DEPARTMENTS_VIEW), true);
        }

        $status = in_array($request['status'] ?? null, ['all', 'active', 'inactive'], true)
            ? (string) $request['status']
            : DepartmentFilterDTO::STATUS_ALL;

        $paginator = $this->getDepartmentsAction->execute(DepartmentFilterDTO::fromArray([
            'status' => $status,
            'search' => $search,
            'per_page' => $perPage,
        ]));

        return [
            'module' => 'departments',
            'total' => $paginator->total(),
            'records' => collect($paginator->items())->map(static fn (Department $dept): array => [
                'id' => (int) $dept->id,
                'name' => (string) $dept->name,
                'description' => $dept->description,
                'is_active' => (bool) $dept->is_active,
                'created_at' => $dept->created_at?->toISOString(),
            ])->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function searchRoles(User $actor, ?string $search, int $perPage): array
    {
        if (! $this->hasPermission($actor, SystemPermission::ROLES_VIEW)) {
            return json_decode($this->permissionDenied(SystemPermission::ROLES_VIEW), true);
        }

        $paginator = $this->getRolesAction->execute(RoleFilterDTO::fromArray([
            'search' => $search,
            'per_page' => $perPage,
        ]));

        return [
            'module' => 'roles',
            'total' => $paginator->total(),
            'records' => collect($paginator->items())->map(static fn (Role $role): array => [
                'id' => (int) $role->id,
                'name' => (string) $role->name,
                'label' => (string) ($role->label ?? $role->name),
                'description' => $role->description,
                'is_system' => (bool) ($role->is_system ?? false),
                'is_template' => (bool) ($role->is_template ?? true),
                'users_count' => (int) ($role->users_count ?? 0),
                'permissions_count' => (int) ($role->permissions_count ?? 0),
            ])->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function searchActivityLogs(User $actor, Request $request, ?string $search, int $perPage): array
    {
        if (! $this->hasPermission($actor, SystemPermission::ACTIVITY_LOGS_VIEW)) {
            return json_decode($this->permissionDenied(SystemPermission::ACTIVITY_LOGS_VIEW), true);
        }

        $paginator = $this->getActivityLogsAction->execute(ActivityLogFilterDTO::fromArray([
            'period' => $request['period'] ?? ActivityLogFilterDTO::PERIOD_ALL,
            'log_name' => $request['log_name'] ?? null,
            'event' => $request['event'] ?? null,
            'causer_id' => $request['user_id'] ?? null,
            'search' => $search,
            'per_page' => $perPage,
        ]));

        return [
            'module' => 'activity_logs',
            'total' => $paginator->total(),
            'records' => collect($paginator->items())->map(static fn (Activity $activity): array => [
                'id' => (int) $activity->id,
                'module' => $activity->log_name,
                'event' => $activity->event,
                'description' => $activity->description,
                'subject_type' => $activity->subject_type ? class_basename($activity->subject_type) : null,
                'subject_id' => $activity->subject_id,
                'causer_id' => $activity->causer_id,
                'causer_name' => $activity->causer?->name,
                'created_at' => $activity->created_at?->toISOString(),
            ])->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function searchUserAttachments(User $actor, Request $request, ?string $search, int $perPage): array
    {
        if (! $this->hasPermission($actor, SystemPermission::USER_ATTACHMENTS_VIEW)) {
            return json_decode($this->permissionDenied(SystemPermission::USER_ATTACHMENTS_VIEW), true);
        }

        $userId = isset($request['user_id']) ? (int) $request['user_id'] : null;
        $paginator = $this->getAllUserAttachmentsAction->execute($search, $userId, $perPage);

        return [
            'module' => 'user_attachments',
            'total' => $paginator->total(),
            'records' => collect($paginator->items())->map(static fn (UserAttachment $attachment): array => [
                'id' => (int) $attachment->id,
                'name' => (string) $attachment->name,
                'user_id' => (int) $attachment->user_id,
                'user_name' => $attachment->user?->name,
                'uploaded_by_name' => $attachment->uploader?->name,
                'created_at' => $attachment->created_at?->toISOString(),
            ])->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function searchArchiveFolders(User $actor, Request $request, ?string $search, int $perPage): array
    {
        if (! $this->hasPermission($actor, SystemPermission::ARCHIVE_VIEW)) {
            return json_decode($this->permissionDenied(SystemPermission::ARCHIVE_VIEW), true);
        }

        $filterInput = [
            'department_id' => $request['department_id'] ?? null,
            'search' => $search,
            'all_levels' => $search !== null || isset($request['department_id']),
            'per_page' => $perPage,
        ];

        if (isset($request['folder_id'])) {
            $filterInput['parent_id'] = (int) $request['folder_id'];
        }

        $result = $this->listFoldersAction->execute(FolderFilterDTO::fromArray($filterInput), $actor);
        $accessibleDeptIds = $this->archiveFolderAccessGuard->accessibleDepartmentIds($actor);

        $records = collect($result['paginator']->items())
            ->filter(fn (Folder $folder): bool => $this->archiveFolderAccessGuard->canAccessFolderWith($folder, $accessibleDeptIds))
            ->map(static fn (Folder $folder): array => [
                'id' => (int) $folder->id,
                'name' => (string) $folder->name,
                'parent_id' => $folder->parent_id !== null ? (int) $folder->parent_id : null,
                'department_id' => $folder->department_id !== null ? (int) $folder->department_id : null,
                'department_name' => $folder->department?->name,
                'children_count' => (int) ($folder->children_count ?? 0),
                'files_count' => (int) ($folder->files_count ?? 0),
                'created_at' => $folder->created_at?->toISOString(),
            ])
            ->values()
            ->all();

        return [
            'module' => 'archive_folders',
            'root_folder' => [
                'id' => (int) $result['rootFolder']->id,
                'name' => (string) $result['rootFolder']->name,
            ],
            'returned_count' => count($records),
            'records' => $records,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function searchArchiveFiles(User $actor, Request $request, ?string $search, int $perPage): array
    {
        if (! $this->hasPermission($actor, SystemPermission::ARCHIVE_VIEW)) {
            return json_decode($this->permissionDenied(SystemPermission::ARCHIVE_VIEW), true);
        }

        $status = in_array($request['status'] ?? null, [File::STATUS_PENDING, File::STATUS_UPLOADING, File::STATUS_UPLOADED, File::STATUS_FAILED], true)
            ? (string) $request['status']
            : null;

        $paginator = $this->listFilesAction->execute(FileFilterDTO::fromArray([
            'folder_id' => $request['folder_id'] ?? null,
            'department_id' => $request['department_id'] ?? null,
            'status' => $status,
            'extension' => $request['extension'] ?? null,
            'search' => $search,
            'per_page' => $perPage,
        ]), $actor);

        return [
            'module' => 'archive_files',
            'total' => $paginator->total(),
            'records' => collect($paginator->items())->map(static fn (File $file): array => [
                'id' => (int) $file->id,
                'original_name' => (string) $file->original_name,
                'extension' => $file->extension,
                'mime_type' => $file->mime_type,
                'size_bytes' => (int) $file->size,
                'status' => (string) $file->status,
                'folder_id' => (int) $file->folder_id,
                'folder_name' => $file->folder?->name,
                'department_id' => $file->folder?->department_id,
                'uploader_name' => $file->uploader?->name,
                'created_at' => $file->created_at?->toISOString(),
            ])->values()->all(),
        ];
    }
}
