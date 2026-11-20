<?php

namespace App\Modules\ActivityLogs\Presentation\API\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ActivityLogs\Application\Actions\GetActivityLogStatsAction;
use App\Shared\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ActivityLogStatsController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly GetActivityLogStatsAction $getActivityLogStatsAction,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $module = $request->query('module') ?? $request->query('log_name');
        $logName = is_string($module) && trim($module) !== '' ? trim($module) : null;

        $stats = $this->getActivityLogStatsAction->execute($logName);

        return $this->success(
            data: $stats->toArray(),
            message: 'تم جلب إحصائيات سجلات النشاط بنجاح.',
            statusCode: 200
        );
    }
}
