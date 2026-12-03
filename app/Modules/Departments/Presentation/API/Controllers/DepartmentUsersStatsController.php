<?php

namespace App\Modules\Departments\Presentation\API\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Departments\Application\Actions\GetDepartmentsUsersStatsAction;
use App\Modules\Departments\Presentation\API\Resources\DepartmentUsersStatsResource;
use App\Modules\Identity\Domain\Services\DepartmentScopeResolver;
use App\Modules\Identity\Domain\ValueObjects\DepartmentScope;
use App\Shared\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DepartmentUsersStatsController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly GetDepartmentsUsersStatsAction $getDepartmentsUsersStatsAction,
        private readonly DepartmentScopeResolver $departmentScopeResolver = new DepartmentScopeResolver,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $scope = $this->departmentScopeResolver->resolveFor($request->user());
        $departments = $this->getDepartmentsUsersStatsAction->execute($scope->departmentIds);

        return $this->success(
            data: DepartmentUsersStatsResource::collection($departments)->resolve($request),
            message: $scope->hasNoDepartments()
                ? DepartmentScope::NO_DEPARTMENT_LIST_MESSAGE
                : 'تم جلب إحصائيات المستخدمين في الأقسام بنجاح.',
            statusCode: 200
        );
    }
}
