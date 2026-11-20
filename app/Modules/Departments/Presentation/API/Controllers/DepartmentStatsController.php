<?php

namespace App\Modules\Departments\Presentation\API\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Departments\Application\Actions\GetDepartmentStatsAction;
use App\Shared\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;

class DepartmentStatsController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly GetDepartmentStatsAction $getDepartmentStatsAction,
    ) {}

    public function __invoke(): JsonResponse
    {
        $stats = $this->getDepartmentStatsAction->execute();

        return $this->success(
            data: $stats->toArray(),
            message: 'تم جلب إحصائيات الأقسام بنجاح.',
            statusCode: 200
        );
    }
}
