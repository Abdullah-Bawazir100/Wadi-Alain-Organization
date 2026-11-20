<?php

namespace App\Modules\Departments\Presentation\API\Controllers;
use App\Http\Controllers\Controller;
use App\Modules\Departments\Application\Actions\CountActiveDepartmentsAction;
use App\Modules\Departments\Application\Actions\CountDeactivateDepartmentsAction;
use App\Modules\Departments\Application\Actions\CountDepartmentsAction;
use App\Modules\Departments\Application\Actions\GetAllDeactivateDepartmentsAction;
use App\Modules\Departments\Presentation\API\Resources\DepartmentResource;
use App\Shared\Traits\ApiResponseTrait;

class DepartmentInvokeController extends Controller
{
    use ApiResponseTrait;
    public function __construct(
        private GetAllDeactivateDepartmentsAction $getAllDeactivateDepartmentsAction,
        private CountDepartmentsAction $countDepartmentsAction,
        private CountActiveDepartmentsAction $countActiveDepartmentsAction,
        private CountDeactivateDepartmentsAction $countDeactivateDepartmentsAction
    )
    {}

    public function index()
    {
        $departments = $this->getAllDeactivateDepartmentsAction->execute();

        return $this->success(
            data: DepartmentResource::collection($departments)->resolve(request()),
            message: 'تم جلب الأقسام بنجاح.',
            statusCode: 200
        );
    }

    public function countDepartments()
    {
        $departmentsCount = $this->countDepartmentsAction->execute();
        $activeDepartmentsCount = $this->countActiveDepartmentsAction->execute();
        $deactivateDepartmentsCount = $this->countDeactivateDepartmentsAction->execute();

        return $this->success(
            data: [
                'departments-count' => $departmentsCount,
                'active-departments-count' => $activeDepartmentsCount,
                'deactivate-departments-count' => $deactivateDepartmentsCount
            ],
            message: 'تم جلب إحصائيات الأقسام بنجاح.',
            statusCode: 200
        );
    }

}
