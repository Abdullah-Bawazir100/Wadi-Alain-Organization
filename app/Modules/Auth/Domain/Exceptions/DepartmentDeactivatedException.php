<?php

namespace App\Modules\Auth\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

class DepartmentDeactivatedException extends DomainException
{
    /**
     * @param  list<array{id: int, name: string}>  $departments
     */
    public function __construct(
        string $message,
        public readonly array $departments = [],
        int $code = 403,
    ) {
        parent::__construct($message, $code);
    }

    /**
     * @param  list<array{id: int, name: string}>  $departments
     */
    public static function allDepartmentsDeactivated(array $departments): self
    {
        if (count($departments) === 1) {
            $name = $departments[0]['name'];

            return new self(
                message: "القسم الذي تعمل فيه ({$name}) موقف حالياً، لا يمكنك الوصول إلى النظام يرجى التواصل مع الإدارة.",
                departments: $departments,
            );
        }

        return new self(
            message: 'جميع الأقسام التي تعمل فيها موقفة حالياً، لا يمكنك الوصول إلى النظام يرجى التواصل مع الإدارة.',
            departments: $departments,
        );
    }

    public static function forDepartment(int $departmentId, string $departmentName): self
    {
        return new self(
            message: "القسم الذي تعمل فيه ({$departmentName}) موقف حالياً، لا يمكنك الوصول إليه يرجى التواصل مع الإدارة.",
            departments: [
                ['id' => $departmentId, 'name' => $departmentName],
            ],
        );
    }

    /**
     * @return array{code: string, departments: list<array{id: int, name: string}>}
     */
    public function errors(): array
    {
        return [
            'code' => 'DEPARTMENT_DEACTIVATED',
            'departments' => $this->departments,
        ];
    }
}
