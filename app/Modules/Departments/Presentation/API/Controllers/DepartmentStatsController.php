<?php

namespace App\Modules\Departments\Presentation\API\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Departments\Application\Actions\GetDepartmentStatsAction;
use App\Modules\Identity\Domain\Services\DepartmentScopeResolver;
use App\Modules\Identity\Domain\ValueObjects\DepartmentScope;
use App\Shared\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DepartmentStatsController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly GetDepartmentStatsAction $getDepartmentStatsAction,
        private readonly DepartmentScopeResolver $departmentScopeResolver = new DepartmentScopeResolver,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $scope = $this->departmentScopeResolver->resolveFor($request->user());
        $stats = $this->getDepartmentStatsAction->execute($scope->departmentIds);

        return $this->success(
            data: $stats->toArray(),
            message: $scope->hasNoDepartments()
                ? DepartmentScope::NO_DEPARTMENT_LIST_MESSAGE
                : 'تم جلب إحصائيات الأقسام بنجاح.',
            statusCode: 200
        );
    }
}
