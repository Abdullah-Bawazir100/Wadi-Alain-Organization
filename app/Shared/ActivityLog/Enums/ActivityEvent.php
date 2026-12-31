<?php

namespace App\Shared\ActivityLog\Enums;

enum ActivityEvent: string
{
    case CREATED = 'created';
    case UPDATED = 'updated';
    case DELETED = 'deleted';
    case ACTIVATED = 'activated';
    case DEACTIVATED = 'deactivated';
    case RESTORED = 'restored';
    case FORCE_DELETED = 'force_deleted';
    case ARCHIVED = 'archived';
    case SHARED_LINK_CREATED = 'shared_link_created';
    case SHARED_LINK_ACCESSED = 'shared_link_accessed';
    case SHARED_LINK_EXPIRED_ATTEMPT = 'shared_link_expired_attempt';
    case SHARED_LINK_DOWNLOADED = 'shared_link_downloaded';
    case SHARED_LINK_REVOKED = 'shared_link_revoked';
    case SHARED_LINK_UNAUTHORIZED_ATTEMPT = 'shared_link_unauthorized_attempt';
    case LOGGED_IN = 'logged_in';
    case LOGGED_OUT = 'logged_out';
    case PASSWORD_CHANGED = 'password_changed';
    case PASSWORD_RESET_REQUESTED = 'password_reset_requested';
    case LOGIN_LOCKED = 'login_locked';
    case BACKUP_REQUESTED = 'backup_requested';
    case BACKUP_COMPLETED = 'backup_completed';
    case BACKUP_FAILED = 'backup_failed';
    case BACKUP_SKIPPED_UNCHANGED = 'backup_skipped_unchanged';
    case BACKUP_RESTORE_REQUESTED = 'backup_restore_requested';
    case BACKUP_RESTORED = 'backup_restored';
    case BACKUP_RESTORE_FAILED = 'backup_restore_failed';
    case BACKUP_DOWNLOADED = 'backup_downloaded';

    public function label(): string
    {
        return match ($this) {
            self::CREATED => 'إنشاء',
            self::UPDATED => 'تحديث',
            self::DELETED => 'حذف',
            self::ACTIVATED => 'تفعيل',
            self::DEACTIVATED => 'إيقاف',
            self::RESTORED => 'استعادة',
            self::FORCE_DELETED => 'حذف نهائي',
            self::ARCHIVED => 'أرشفة',
            self::SHARED_LINK_CREATED => 'إنشاء رابط مشاركة',
            self::SHARED_LINK_ACCESSED => 'فتح رابط مشاركة',
            self::SHARED_LINK_EXPIRED_ATTEMPT => 'محاولة فتح رابط منتهي',
            self::SHARED_LINK_DOWNLOADED => 'تنزيل عبر رابط مشاركة',
            self::SHARED_LINK_REVOKED => 'إلغاء رابط مشاركة',
            self::SHARED_LINK_UNAUTHORIZED_ATTEMPT => 'محاولة وصول غير مصرح به للمشاركة',
            self::LOGGED_IN => 'تسجيل دخول',
            self::LOGGED_OUT => 'تسجيل خروج',
            self::PASSWORD_CHANGED => 'تغيير كلمة المرور',
            self::PASSWORD_RESET_REQUESTED => 'طلب استعادة كلمة المرور',
            self::LOGIN_LOCKED => 'إقفال تسجيل الدخول',
            self::BACKUP_REQUESTED => 'طلب نسخة احتياطية',
            self::BACKUP_COMPLETED => 'اكتمال نسخة احتياطية',
            self::BACKUP_FAILED => 'فشل نسخة احتياطية',
            self::BACKUP_SKIPPED_UNCHANGED => 'تخطي نسخة احتياطية (لا تغييرات)',
            self::BACKUP_RESTORE_REQUESTED => 'طلب استعادة نسخة احتياطية',
            self::BACKUP_RESTORED => 'استعادة نسخة احتياطية',
            self::BACKUP_RESTORE_FAILED => 'فشل استعادة نسخة احتياطية',
            self::BACKUP_DOWNLOADED => 'تنزيل نسخة احتياطية',
        };
    }

    public static function labelFor(?string $event): ?string
    {
        if ($event === null) {
            return null;
        }

        return self::tryFrom($event)?->label() ?? $event;
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }

    /**
     * Return all available events formatted for frontend dropdown menus.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $case): array => [
                'value' => $case->value,
                'label' => $case->label(),
            ],
            self::cases()
        );
    }

    public static function isAllValue(?string $value): bool
    {
        if ($value === null) {
            return false;
        }

        return in_array(mb_strtolower(trim($value)), ['all', 'الكل'], true);
    }

    /**
     * Resolve an incoming English key or official Arabic label into an ActivityEvent case.
     */
    public static function resolve(?string $value): ?self
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        $trimmed = trim($value);
        $byKey = self::tryFrom(mb_strtolower($trimmed));

        if ($byKey !== null) {
            return $byKey;
        }

        foreach (self::cases() as $case) {
            if ($case->label() === $trimmed) {
                return $case;
            }
        }

        return null;
    }

    /**
     * Normalize an incoming event filter (English key or Arabic label) to its stored value.
     */
    public static function normalize(?string $value): ?string
    {
        if ($value === null || trim($value) === '' || self::isAllValue($value)) {
            return null;
        }

        $trimmed = trim($value);

        return self::resolve($trimmed)?->value ?? $trimmed;
    }

    /**
     * Return stored event keys whose English value or Arabic label matches a search term.
     *
     * @return list<string>
     */
    public static function matchingValuesForSearch(string $term): array
    {
        $needle = mb_strtolower(trim($term));

        if ($needle === '') {
            return [];
        }

        $matched = [];

        foreach (self::cases() as $case) {
            if (str_contains(mb_strtolower($case->value), $needle) || str_contains(mb_strtolower($case->label()), $needle)) {
                $matched[] = $case->value;
            }
        }

        return $matched;
    }
}
