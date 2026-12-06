<?php

namespace App\Modules\Departments\Presentation\API\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Departments\Application\Actions\GetDepartmentsWithUsersAction;
use App\Modules\Departments\Presentation\API\Resources\DepartmentWithUsersResource;
use App\Shared\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DepartmentsWithUsersController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly GetDepartmentsWithUsersAction $getDepartmentsWithUsersAction,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $perPage = (int) $request->query('per_page', 15);
        $departments = $this->getDepartmentsWithUsersAction->execute($perPage);

        return $this->paginated(
            paginator: $departments,
            resourceClass: DepartmentWithUsersResource::class,
            message: 'تم جلب الأقسام مع المستخدمين المرتبطين بها بنجاح.',
            statusCode: 200
        );
    }
}
