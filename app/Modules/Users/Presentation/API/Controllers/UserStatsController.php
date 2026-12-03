<?php

namespace App\Modules\Users\Presentation\API\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Domain\Services\DepartmentScopeResolver;
use App\Modules\Identity\Domain\ValueObjects\DepartmentScope;
use App\Modules\Users\Application\Actions\GetUserStatsAction;
use App\Shared\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserStatsController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly GetUserStatsAction $getUserStatsAction,
        private readonly DepartmentScopeResolver $departmentScopeResolver = new DepartmentScopeResolver,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $scope = $this->departmentScopeResolver->resolveFor($request->user());
        $stats = $this->getUserStatsAction->execute($scope->departmentIds);

        return $this->success(
            data: $stats->toArray(),
            message: $scope->hasNoDepartments()
                ? DepartmentScope::NO_DEPARTMENT_LIST_MESSAGE
                : 'تم جلب إحصائيات المستخدمين بنجاح.',
            statusCode: 200
        );
    }
}
