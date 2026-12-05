<?php

namespace App\Modules\Departments\Presentation\API\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Departments\Application\Actions\GetDepartmentsUsersStatsAction;
use App\Modules\Departments\Presentation\API\Resources\DepartmentUsersStatsResource;
use App\Shared\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;

class DepartmentUsersStatsController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly GetDepartmentsUsersStatsAction $getDepartmentsUsersStatsAction,
    ) {}

    public function __invoke(): JsonResponse
    {
        $departments = $this->getDepartmentsUsersStatsAction->execute();

        return $this->success(
            data: DepartmentUsersStatsResource::collection($departments)->resolve(request()),
            message: 'تم جلب إحصائيات المستخدمين في الأقسام بنجاح.',
            statusCode: 200
        );
    }
}
