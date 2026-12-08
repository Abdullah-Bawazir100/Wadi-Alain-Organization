<?php

namespace App\Shared\Archive\Contracts;

use App\Models\Department;
use App\Models\Folder;
use App\Models\User;

interface DepartmentArchiveProvisionerInterface
{
    public function provisionForDepartment(Department $department, ?User $actor = null): Folder;

    public function syncDepartmentName(Department $department, string $oldName, ?User $actor = null): Folder;
}
