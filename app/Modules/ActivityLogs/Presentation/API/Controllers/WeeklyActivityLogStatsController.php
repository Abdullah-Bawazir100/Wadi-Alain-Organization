<?php

namespace App\Modules\ActivityLogs\Presentation\API\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ActivityLogs\Application\Actions\GetWeeklyActivityLogStatsAction;
use App\Modules\ActivityLogs\Application\DTOs\WeeklyActivityStatsFilterDTO;
use App\Modules\ActivityLogs\Presentation\API\Requests\WeeklyActivityLogStatsRequest;
use App\Shared\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;

class WeeklyActivityLogStatsController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly GetWeeklyActivityLogStatsAction $getWeeklyActivityLogStatsAction,
    ) {}

    public function __invoke(WeeklyActivityLogStatsRequest $request): JsonResponse
    {
        $filter = WeeklyActivityStatsFilterDTO::fromArray($request->validated());
        $weeklyStats = $this->getWeeklyActivityLogStatsAction->execute($filter);

        return $this->success(
            data: [
                'weekly_activity_statistics' => $weeklyStats->toArray(),
            ],
            message: 'تم جلب الإحصائيات الأسبوعية لسجلات النشاط بنجاح.',
            statusCode: 200
        );
    }
}
