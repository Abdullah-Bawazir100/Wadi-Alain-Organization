<?php

namespace App\Modules\Home\Presentation\API\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Home\Application\Actions\GetHomeOverviewStatsAction;
use App\Shared\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;

/**
 * Return system-wide general overview statistics for all active authenticated employees.
 */
class HomeOverviewStatsController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly GetHomeOverviewStatsAction $getHomeOverviewStatsAction,
    ) {}

    public function __invoke(): JsonResponse
    {
        $stats = $this->getHomeOverviewStatsAction->execute();

        return $this->success(
            data: $stats->toArray(),
            message: 'تم جلب إحصائيات الصفحة الرئيسية بنجاح.',
            statusCode: 200
        );
    }
}
