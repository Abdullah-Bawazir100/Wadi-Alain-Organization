<?php

namespace App\Modules\ActivityLogs\Presentation\API\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ActivityLogs\Application\Actions\FindActivityLogByIdAction;
use App\Modules\ActivityLogs\Application\Actions\GetActivityLogsAction;
use App\Modules\ActivityLogs\Application\Actions\GetSubjectActivityLogsAction;
use App\Modules\ActivityLogs\Application\Actions\GetWeeklyActivityLogsAction;
use App\Modules\ActivityLogs\Application\DTOs\ActivityLogFilterDTO;
use App\Modules\ActivityLogs\Presentation\API\Requests\IndexActivityLogRequest;
use App\Modules\ActivityLogs\Presentation\API\Requests\SubjectActivityLogRequest;
use App\Modules\ActivityLogs\Presentation\API\Resources\ActivityLogResource;
use App\Shared\ActivityLog\Enums\ActivityEvent;
use App\Shared\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;

class ActivityLogController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly GetActivityLogsAction $getActivityLogsAction,
        private readonly FindActivityLogByIdAction $findActivityLogByIdAction,
        private readonly GetSubjectActivityLogsAction $getSubjectActivityLogsAction,
        private readonly GetWeeklyActivityLogsAction $getWeeklyActivityLogsAction,
    ) {}

    public function index(IndexActivityLogRequest $request): JsonResponse
    {
        $filter = ActivityLogFilterDTO::fromArray($request->validated());
        $logs = $this->getActivityLogsAction->execute($filter);

        return $this->paginated(
            paginator: $logs,
            resourceClass: ActivityLogResource::class,
            message: 'تم جلب سجلات النشاط بنجاح.',
            statusCode: 200,
            extraMeta: [
                'events' => ActivityEvent::options(),
            ]
        );
    }

    public function show(int $activityLog): JsonResponse
    {
        $log = $this->findActivityLogByIdAction->execute($activityLog);

        return $this->success(
            data: new ActivityLogResource($log),
            message: 'تم جلب سجل النشاط بنجاح.',
            statusCode: 200
        );
    }

    public function forSubject(string $module, int $subjectId, SubjectActivityLogRequest $request): JsonResponse
    {
        $perPage = (int) ($request->validated('per_page') ?? 15);
        $logs = $this->getSubjectActivityLogsAction->execute($module, $subjectId, $perPage);

        return $this->paginated(
            paginator: $logs,
            resourceClass: ActivityLogResource::class,
            message: 'تم جلب سجل عمليات العنصر بنجاح.',
            statusCode: 200
        );
    }

    public function byWeek(string $week, IndexActivityLogRequest $request): JsonResponse
    {
        $filter = ActivityLogFilterDTO::fromArray($request->validated());
        $result = $this->getWeeklyActivityLogsAction->execute($week, $filter);

        return $this->paginated(
            paginator: $result['logs'],
            resourceClass: ActivityLogResource::class,
            message: 'تم جلب سجلات الأسبوع بنجاح.',
            statusCode: 200,
            extraMeta: [
                'week_start' => $result['week']->weekStartString(),
                'week_end' => $result['week']->weekEndString(),
            ]
        );
    }
}
