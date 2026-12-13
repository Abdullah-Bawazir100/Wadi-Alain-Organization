<?php

namespace App\Modules\AI\Application\Tools;

use App\Models\Department;
use App\Models\File;
use App\Models\Folder;
use App\Models\User;
use App\Models\UserAttachment;
use App\Modules\ActivityLogs\Application\Actions\FindActivityLogByIdAction;
use App\Modules\Archive\Application\Actions\GetFileDetailsAction;
use App\Modules\Archive\Application\Actions\GetFolderDetailsAction;
use App\Modules\Departments\Application\Actions\FindDepartmentByIdAction;
use App\Modules\Identity\Application\Actions\FindRoleByIdAction;
use App\Modules\Identity\Domain\Enums\SystemPermission;
use App\Modules\Settings\Application\Actions\GetSystemSettingsAction;
use App\Modules\Users\Application\Actions\FindUserAttachmentAction;
use App\Modules\Users\Application\Actions\FindUserByIdAction;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Ai\Tools\Request;

class GetRecordDetailsTool extends AbstractReadOnlyTool
{
    private const MODULES = [
        'user',
        'department',
        'role',
        'activity_log',
        'user_attachment',
        'archive_folder',
        'archive_file',
        'settings',
    ];

    public function __construct(
        private readonly FindUserByIdAction $findUserByIdAction,
        private readonly FindDepartmentByIdAction $findDepartmentByIdAction,
        private readonly FindRoleByIdAction $findRoleByIdAction,
        private readonly FindActivityLogByIdAction $findActivityLogByIdAction,
        private readonly FindUserAttachmentAction $findUserAttachmentAction,
        private readonly GetFolderDetailsAction $getFolderDetailsAction,
        private readonly GetFileDetailsAction $getFileDetailsAction,
        private readonly GetSystemSettingsAction $getSystemSettingsAction,
    ) {}

    public function name(): string
    {
        return 'get_record_details';
    }

    public function description(): string
    {
        return 'Get detailed read-only information about a specific record by module and ID (user, department, role, activity_log, user_attachment, archive_folder, archive_file, or settings). Enforces user permissions and department guards.';
    }

    public function isAvailableFor(User $actor): bool
    {
        return $this->hasPermission($actor, SystemPermission::USERS_VIEW)
            || $this->hasPermission($actor, SystemPermission::DEPARTMENTS_VIEW)
            || $this->hasPermission($actor, SystemPermission::ROLES_VIEW)
            || $this->hasPermission($actor, SystemPermission::ACTIVITY_LOGS_VIEW)
            || $this->hasPermission($actor, SystemPermission::USER_ATTACHMENTS_VIEW)
            || $this->hasPermission($actor, SystemPermission::ARCHIVE_VIEW)
            || $this->hasPermission($actor, SystemPermission::SETTINGS_VIEW);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'module' => $schema->string()
                ->enum(self::MODULES)
                ->description('Record entity type.')
                ->required(),
            'id' => $schema->integer()
                ->min(1)
                ->description('Record ID (required for all modules except settings).'),
            'user_id' => $schema->integer()
                ->min(1)
                ->description('Optional owner user ID when fetching a user_attachment.'),
        ];
    }

    public function handle(Request $request): string
    {
        return $this->executeSafely(
            $request,
            [
                'module' => ['required', 'string', Rule::in(self::MODULES)],
                'id' => ['nullable', 'integer', 'min:1'],
                'user_id' => ['nullable', 'integer', 'min:1'],
            ],
            function (User $actor) use ($request): array {
                $module = (string) $request->string('module');
                $id = isset($request['id']) ? (int) $request['id'] : null;

                if ($module !== 'settings' && $id === null) {
                    return [
                        'ok' => false,
                        'error' => 'معرف السجل (id) مطلوب لهذا النوع.',
                    ];
                }

                return match ($module) {
                    'user' => $this->getUser($actor, (int) $id),
                    'department' => $this->getDepartment($actor, (int) $id),
                    'role' => $this->getRole($actor, (int) $id),
                    'activity_log' => $this->getActivityLog($actor, (int) $id),
                    'user_attachment' => $this->getUserAttachment($actor, (int) $id, isset($request['user_id']) ? (int) $request['user_id'] : null),
                    'archive_folder' => $this->getArchiveFolder($actor, (int) $id),
                    'archive_file' => $this->getArchiveFile($actor, (int) $id),
                    'settings' => $this->getSettings($actor),
                };
            }
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function getUser(User $actor, int $id): array
    {
        if (! $this->hasPermission($actor, SystemPermission::USERS_VIEW)) {
            return json_decode($this->permissionDenied(SystemPermission::USERS_VIEW), true);
        }

        $user = $this->findUserByIdAction->execute($id);

        return [
            'module' => 'user',
            'record' => [
                'id' => (int) $user->id,
                'name' => (string) $user->name,
                'user_name' => (string) $user->user_name,
                'email' => (string) $user->email,
                'phone' => $user->phone,
                'is_active' => (bool) $user->is_active,
                'must_change_password' => (bool) $user->must_change_password,
                'last_login_at' => $user->last_login_at?->toISOString(),
                'departments' => $user->departments->map(static fn (Department $dept): array => [
                    'id' => (int) $dept->id,
                    'name' => (string) $dept->name,
                    'is_active' => (bool) $dept->is_active,
                    'user_is_active' => (bool) ($dept->pivot?->is_active ?? true),
                ])->values()->all(),
                'roles' => $user->roles->map(static fn ($role): array => [
                    'id' => (int) $role->id,
                    'name' => (string) $role->name,
                    'label' => (string) ($role->label ?? $role->name),
                ])->values()->all(),
                'created_at' => $user->created_at?->toISOString(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function getDepartment(User $actor, int $id): array
    {
        if (! $this->hasPermission($actor, SystemPermission::DEPARTMENTS_VIEW)) {
            return json_decode($this->permissionDenied(SystemPermission::DEPARTMENTS_VIEW), true);
        }

        $department = $this->findDepartmentByIdAction->execute($id, $actor);

        return [
            'module' => 'department',
            'record' => [
                'id' => (int) $department->id,
                'name' => (string) $department->name,
                'description' => $department->description,
                'is_active' => (bool) $department->is_active,
                'active_users_count' => $department->users()->wherePivot('is_active', true)->count(),
                'total_users_count' => $department->users()->count(),
                'created_at' => $department->created_at?->toISOString(),
                'updated_at' => $department->updated_at?->toISOString(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function getRole(User $actor, int $id): array
    {
        if (! $this->hasPermission($actor, SystemPermission::ROLES_VIEW)) {
            return json_decode($this->permissionDenied(SystemPermission::ROLES_VIEW), true);
        }

        $role = $this->findRoleByIdAction->execute($id);

        return [
            'module' => 'role',
            'record' => [
                'id' => (int) $role->id,
                'name' => (string) $role->name,
                'label' => (string) ($role->label ?? $role->name),
                'description' => $role->description,
                'is_system' => (bool) ($role->is_system ?? false),
                'is_template' => (bool) ($role->is_template ?? true),
                'users_count' => (int) ($role->users_count ?? 0),
                'permissions' => $role->permissions->pluck('name')->values()->all(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function getActivityLog(User $actor, int $id): array
    {
        if (! $this->hasPermission($actor, SystemPermission::ACTIVITY_LOGS_VIEW)) {
            return json_decode($this->permissionDenied(SystemPermission::ACTIVITY_LOGS_VIEW), true);
        }

        $activity = $this->findActivityLogByIdAction->execute($id);

        return [
            'module' => 'activity_log',
            'record' => [
                'id' => (int) $activity->id,
                'log_name' => $activity->log_name,
                'event' => $activity->event,
                'description' => $activity->description,
                'subject_type' => $activity->subject_type ? class_basename($activity->subject_type) : null,
                'subject_id' => $activity->subject_id,
                'causer_id' => $activity->causer_id,
                'causer_name' => $activity->causer?->name,
                'properties' => $activity->properties?->toArray(),
                'created_at' => $activity->created_at?->toISOString(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function getUserAttachment(User $actor, int $id, ?int $userId): array
    {
        if (! $this->hasPermission($actor, SystemPermission::USER_ATTACHMENTS_VIEW)) {
            return json_decode($this->permissionDenied(SystemPermission::USER_ATTACHMENTS_VIEW), true);
        }

        $attachment = $userId !== null
            ? $this->findUserAttachmentAction->execute($userId, $id)
            : UserAttachment::query()->with(['user', 'uploader'])->find($id);

        if ($attachment === null) {
            return [
                'ok' => false,
                'error' => 'المرفق المطلوب غير موجود.',
            ];
        }

        return [
            'module' => 'user_attachment',
            'record' => [
                'id' => (int) $attachment->id,
                'name' => (string) $attachment->name,
                'user_id' => (int) $attachment->user_id,
                'user_name' => $attachment->user?->name,
                'uploaded_by' => $attachment->uploaded_by,
                'uploaded_by_name' => $attachment->uploader?->name,
                'created_at' => $attachment->created_at?->toISOString(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function getArchiveFolder(User $actor, int $id): array
    {
        if (! $this->hasPermission($actor, SystemPermission::ARCHIVE_VIEW)) {
            return json_decode($this->permissionDenied(SystemPermission::ARCHIVE_VIEW), true);
        }

        $details = $this->getFolderDetailsAction->execute($id, $actor);
        $folder = $details->folder;

        return [
            'module' => 'archive_folder',
            'record' => [
                'id' => (int) $folder->id,
                'name' => (string) $folder->name,
                'parent_id' => $folder->parent_id !== null ? (int) $folder->parent_id : null,
                'department_id' => $folder->department_id !== null ? (int) $folder->department_id : null,
                'department_name' => $folder->department?->name,
                'breadcrumbs' => $details->breadcrumbs,
                'children_count' => $folder->children->count(),
                'children' => $folder->children->take(20)->map(static fn (Folder $child): array => [
                    'id' => (int) $child->id,
                    'name' => (string) $child->name,
                    'department_id' => $child->department_id !== null ? (int) $child->department_id : null,
                ])->values()->all(),
                'files_count' => $folder->files->count(),
                'files' => $folder->files->take(20)->map(static fn (File $file): array => [
                    'id' => (int) $file->id,
                    'original_name' => (string) $file->original_name,
                    'extension' => $file->extension,
                    'size_bytes' => (int) $file->size,
                    'status' => (string) $file->status,
                ])->values()->all(),
                'created_at' => $folder->created_at?->toISOString(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function getArchiveFile(User $actor, int $id): array
    {
        if (! $this->hasPermission($actor, SystemPermission::ARCHIVE_VIEW)) {
            return json_decode($this->permissionDenied(SystemPermission::ARCHIVE_VIEW), true);
        }

        $file = $this->getFileDetailsAction->execute($id, $actor);

        return [
            'module' => 'archive_file',
            'record' => [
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
                'updated_at' => $file->updated_at?->toISOString(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function getSettings(User $actor): array
    {
        if (! $this->hasPermission($actor, SystemPermission::SETTINGS_VIEW)) {
            return json_decode($this->permissionDenied(SystemPermission::SETTINGS_VIEW), true);
        }

        $settings = $this->getSystemSettingsAction->execute();

        return [
            'module' => 'settings',
            'record' => [
                'password_min_length' => $settings->passwordMinLength,
                'login_max_attempts' => $settings->loginMaxAttempts,
                'login_lockout_minutes' => $settings->loginLockoutMinutes,
            ],
        ];
    }
}
