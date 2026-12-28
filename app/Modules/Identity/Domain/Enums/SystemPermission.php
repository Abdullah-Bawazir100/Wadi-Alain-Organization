<?php

namespace App\Modules\Identity\Domain\Enums;

enum SystemPermission: string
{
    // Users Management
    case USERS_VIEW = 'users.view';
    case USERS_CREATE = 'users.create';
    case USERS_UPDATE = 'users.update';
    case USERS_ACTIVATE = 'users.activate';
    case USERS_DEACTIVATE = 'users.deactivate';
    case USERS_VIEW_STATS = 'users.view-stats';

    // User Attachments Management
    case USER_ATTACHMENTS_VIEW = 'user-attachments.view';
    case USER_ATTACHMENTS_CREATE = 'user-attachments.create';
    case USER_ATTACHMENTS_UPDATE = 'user-attachments.update';
    case USER_ATTACHMENTS_DELETE = 'user-attachments.delete';

    // Departments Management
    case DEPARTMENTS_VIEW = 'departments.view';
    case DEPARTMENTS_CREATE = 'departments.create';
    case DEPARTMENTS_UPDATE = 'departments.update';
    case DEPARTMENTS_ACTIVATE = 'departments.activate';
    case DEPARTMENTS_DEACTIVATE = 'departments.deactivate';
    case DEPARTMENTS_VIEW_STATS = 'departments.view-stats';

    // Activity Logs
    case ACTIVITY_LOGS_VIEW = 'activity-logs.view';
    case ACTIVITY_LOGS_VIEW_STATS = 'activity-logs.view-stats';

    // Roles & Permissions Management
    case ROLES_VIEW = 'roles.view';
    case ROLES_CREATE = 'roles.create';
    case ROLES_UPDATE = 'roles.update';
    case ROLES_DELETE = 'roles.delete';
    case USERS_ASSIGN_ROLES = 'users.assign-roles';

    // System Settings Management
    case SETTINGS_VIEW = 'settings.view';
    case SETTINGS_UPDATE = 'settings.update';

    // Archive Management
    case ARCHIVE_VIEW = 'archive.view';
    case ARCHIVE_CREATE_FOLDERS = 'archive.create-folders';
    case ARCHIVE_UPDATE_FOLDERS = 'archive.update-folders';
    case ARCHIVE_DELETE_FOLDERS = 'archive.delete-folders';
    case ARCHIVE_UPDATE_FILES = 'archive.update-files';
    case ARCHIVE_UPLOAD_FILES = 'archive.upload-files';
    case ARCHIVE_DELETE_FILES = 'archive.delete-files';

    // Recycle Bin Management
    case RECYCLE_BIN_VIEW = 'recycle-bin.view';
    case RECYCLE_BIN_RESTORE = 'recycle-bin.restore';
    case RECYCLE_BIN_FORCE_DELETE = 'recycle-bin.force-delete';

    // Shared Links Management
    case SHARED_LINKS_VIEW = 'shared-links.view';
    case SHARED_LINKS_CREATE = 'shared-links.create';
    case SHARED_LINKS_UPDATE = 'shared-links.update';
    case SHARED_LINKS_REVOKE = 'shared-links.revoke';

    // System Backups Management
    case BACKUPS_CREATE = 'backups.create';
    case BACKUPS_RESTORE = 'backups.restore';

    public const GUARD = 'sanctum';

    public function group(): string
    {
        return match ($this) {
            self::USERS_VIEW,
            self::USERS_CREATE,
            self::USERS_UPDATE,
            self::USERS_ACTIVATE,
            self::USERS_DEACTIVATE,
            self::USERS_VIEW_STATS => 'users',

            self::USER_ATTACHMENTS_VIEW,
            self::USER_ATTACHMENTS_CREATE,
            self::USER_ATTACHMENTS_UPDATE,
            self::USER_ATTACHMENTS_DELETE => 'user_attachments',

            self::DEPARTMENTS_VIEW,
            self::DEPARTMENTS_CREATE,
            self::DEPARTMENTS_UPDATE,
            self::DEPARTMENTS_ACTIVATE,
            self::DEPARTMENTS_DEACTIVATE,
            self::DEPARTMENTS_VIEW_STATS => 'departments',

            self::ACTIVITY_LOGS_VIEW,
            self::ACTIVITY_LOGS_VIEW_STATS => 'activity_logs',

            self::ROLES_VIEW,
            self::ROLES_CREATE,
            self::ROLES_UPDATE,
            self::ROLES_DELETE,
            self::USERS_ASSIGN_ROLES => 'roles',

            self::SETTINGS_VIEW,
            self::SETTINGS_UPDATE => 'settings',

            self::ARCHIVE_VIEW,
            self::ARCHIVE_CREATE_FOLDERS,
            self::ARCHIVE_UPDATE_FOLDERS,
            self::ARCHIVE_DELETE_FOLDERS,
            self::ARCHIVE_UPDATE_FILES,
            self::ARCHIVE_UPLOAD_FILES,
            self::ARCHIVE_DELETE_FILES => 'archive',

            self::RECYCLE_BIN_VIEW,
            self::RECYCLE_BIN_RESTORE,
            self::RECYCLE_BIN_FORCE_DELETE => 'recycle_bin',

            self::SHARED_LINKS_VIEW,
            self::SHARED_LINKS_CREATE,
            self::SHARED_LINKS_UPDATE,
            self::SHARED_LINKS_REVOKE => 'shared_links',

            self::BACKUPS_CREATE,
            self::BACKUPS_RESTORE => 'backups',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::USERS_VIEW => 'عرض المستخدمين',
            self::USERS_CREATE => 'إضافة مستخدم',
            self::USERS_UPDATE => 'تعديل مستخدم',
            self::USERS_ACTIVATE => 'تفعيل مستخدم',
            self::USERS_DEACTIVATE => 'إيقاف مستخدم',
            self::USERS_VIEW_STATS => 'عرض إحصائيات المستخدمين',

            self::USER_ATTACHMENTS_VIEW => 'عرض المرفقات',
            self::USER_ATTACHMENTS_CREATE => 'إضافة مرفق',
            self::USER_ATTACHMENTS_UPDATE => 'تعديل مرفق',
            self::USER_ATTACHMENTS_DELETE => 'حذف مرفق',

            self::DEPARTMENTS_VIEW => 'عرض الأقسام',
            self::DEPARTMENTS_CREATE => 'إضافة قسم',
            self::DEPARTMENTS_UPDATE => 'تعديل قسم',
            self::DEPARTMENTS_ACTIVATE => 'تفعيل قسم',
            self::DEPARTMENTS_DEACTIVATE => 'إيقاف قسم',
            self::DEPARTMENTS_VIEW_STATS => 'عرض إحصائيات الأقسام',

            self::ACTIVITY_LOGS_VIEW => 'عرض سجل النشاط',
            self::ACTIVITY_LOGS_VIEW_STATS => 'عرض إحصائيات سجل النشاط',

            self::ROLES_VIEW => 'عرض الأدوار والصلاحيات',
            self::ROLES_CREATE => 'إضافة دور',
            self::ROLES_UPDATE => 'تعديل دور',
            self::ROLES_DELETE => 'حذف دور',
            self::USERS_ASSIGN_ROLES => 'إسناد الأدوار للمستخدمين',

            self::SETTINGS_VIEW => 'عرض الإعدادات',
            self::SETTINGS_UPDATE => 'تعديل الإعدادات',

            self::ARCHIVE_VIEW => 'عرض الأرشيف والمجلدات والملفات',
            self::ARCHIVE_CREATE_FOLDERS => 'إنشاء مجلدات الأرشيف',
            self::ARCHIVE_UPDATE_FOLDERS => 'تعديل ونقل مجلدات الأرشيف',
            self::ARCHIVE_DELETE_FOLDERS => 'حذف مجلدات الأرشيف',
            self::ARCHIVE_UPDATE_FILES => 'تعديل ونقل ملفات الأرشيف',
            self::ARCHIVE_UPLOAD_FILES => 'رفع ملفات الأرشيف',
            self::ARCHIVE_DELETE_FILES => 'حذف ملفات الأرشيف',

            self::RECYCLE_BIN_VIEW => 'عرض سلة المحذوفات',
            self::RECYCLE_BIN_RESTORE => 'استعادة المحذوفات',
            self::RECYCLE_BIN_FORCE_DELETE => 'الحذف النهائي من سلة المحذوفات',

            self::SHARED_LINKS_VIEW => 'عرض جميع روابط المشاركة',
            self::SHARED_LINKS_CREATE => 'إنشاء رابط مشاركة',
            self::SHARED_LINKS_UPDATE => 'تعديل روابط المشاركة',
            self::SHARED_LINKS_REVOKE => 'إلغاء روابط المشاركة',

            self::BACKUPS_CREATE => 'إنشاء نسخة احتياطية',
            self::BACKUPS_RESTORE => 'استعادة نسخة احتياطية',
        };
    }

    public static function groupLabel(string $group): string
    {
        return match ($group) {
            'users' => 'إدارة المستخدمين',
            'user_attachments' => 'إدارة مرفقات المستخدمين',
            'departments' => 'إدارة الأقسام',
            'activity_logs' => 'سجل النشاط',
            'roles' => 'إدارة الأدوار والصلاحيات',
            'settings' => 'إعدادات النظام',
            'archive' => 'إدارة الأرشيف',
            'recycle_bin' => 'سلة المحذوفات',
            'shared_links' => 'مشاركة الملفات والمجلدات',
            'backups' => 'النسخ الاحتياطي',
            default => $group,
        };
    }

    /**
     * @return list<string>
     */
    public static function groupOrder(): array
    {
        return [
            'users',
            'user_attachments',
            'departments',
            'activity_logs',
            'roles',
            'settings',
            'archive',
            'recycle_bin',
            'shared_links',
            'backups',
        ];
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }

    /**
     * Return all permission names belonging to a module group (accepts underscore or hyphen group keys).
     *
     * @return list<string>
     */
    public static function valuesForGroup(string $group): array
    {
        $normalizedGroup = str_replace('-', '_', mb_strtolower(trim($group)));

        if ($normalizedGroup === '*') {
            return self::values();
        }

        $matched = [];

        foreach (self::cases() as $case) {
            if ($case->group() === $normalizedGroup) {
                $matched[] = $case->value;
            }
        }

        return $matched;
    }

    /**
     * Parse form-data / JSON permission input and expand module shorthands like "users.*" or "users".
     */
    public static function normalizePermissionInput(mixed $raw): mixed
    {
        $items = $raw;

        if (is_string($raw)) {
            $trimmed = trim($raw);

            if ($trimmed === '') {
                return [];
            }

            if (str_starts_with($trimmed, '[') && str_ends_with($trimmed, ']')) {
                $decoded = json_decode($trimmed, true);

                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                    $items = $decoded;
                } else {
                    return $raw;
                }
            } else {
                $items = array_values(array_filter(
                    array_map('trim', explode(',', $trimmed)),
                    static fn (string $part): bool => $part !== ''
                ));
            }
        }

        if (! is_array($items)) {
            return $raw;
        }

        $expanded = [];
        $usedShorthand = false;

        foreach ($items as $item) {
            if (! is_string($item)) {
                $expanded[] = $item;

                continue;
            }

            $clean = trim($item);
            $groupCandidate = str_ends_with($clean, '.*')
                ? substr($clean, 0, -2)
                : $clean;

            $groupPermissions = self::valuesForGroup($groupCandidate);

            if ($groupPermissions !== []) {
                $usedShorthand = true;
                array_push($expanded, ...$groupPermissions);

                continue;
            }

            $expanded[] = $clean;
        }

        return $usedShorthand ? array_values(array_unique($expanded, SORT_REGULAR)) : $expanded;
    }
}
