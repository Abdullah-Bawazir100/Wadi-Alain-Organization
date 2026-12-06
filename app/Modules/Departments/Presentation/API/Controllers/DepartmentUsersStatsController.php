<?php

namespace App\Modules\Departments\Presentation\API\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Departments\Application\Actions\GetDepartmentsUsersStatsAction;
use App\Modules\Departments\Presentation\API\Resources\DepartmentUsersStatsResource;
use App\Shared\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DepartmentUsersStatsController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly GetDepartmentsUsersStatsAction $getDepartmentsUsersStatsAction,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $perPage = (int) $request->query('per_page', 15);
        $departments = $this->getDepartmentsUsersStatsAction->execute($perPage);

        return $this->paginated(
            paginator: $departments,
            resourceClass: DepartmentUsersStatsResource::class,
            message: 'تم جلب إحصائيات المستخدمين في الأقسام بنجاح.',
            statusCode: 200
        );
    }
}
