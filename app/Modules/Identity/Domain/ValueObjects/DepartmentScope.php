<?php

namespace App\Modules\Identity\Domain\ValueObjects;

final readonly class DepartmentScope
{
    public const NO_DEPARTMENT_LIST_MESSAGE = 'لا توجد أقسام مرتبطة بحسابك حالياً لعرض البيانات، يرجى التواصل مع الإدارة لإضافتك إلى قسم.';

    /**
     * @param  list<int>|null  $departmentIds  null = unrestricted (super_admin), [] = no departments, [1,2] = scoped departments
     */
    private function __construct(
        public ?array $departmentIds,
    ) {}

    public static function unrestricted(): self
    {
        return new self(null);
    }

    /**
     * @param  list<int>  $departmentIds
     */
    public static function forDepartments(array $departmentIds): self
    {
        return new self(array_values(array_unique(array_map('intval', $departmentIds))));
    }

    public function isUnrestricted(): bool
    {
        return $this->departmentIds === null;
    }

    public function hasNoDepartments(): bool
    {
        return $this->departmentIds !== null && $this->departmentIds === [];
    }

    public function allowsDepartment(int $departmentId): bool
    {
        if ($this->isUnrestricted()) {
            return true;
        }

        return in_array($departmentId, $this->departmentIds, true);
    }

    /**
     * @param  list<int>  $targetDepartmentIds
     */
    public function allowsAnyDepartment(array $targetDepartmentIds): bool
    {
        if ($this->isUnrestricted()) {
            return true;
        }

        if ($this->departmentIds === [] || $targetDepartmentIds === []) {
            return false;
        }

        return array_intersect($this->departmentIds, array_map('intval', $targetDepartmentIds)) !== [];
    }
}
