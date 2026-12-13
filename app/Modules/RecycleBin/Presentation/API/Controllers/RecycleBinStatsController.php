<?php

namespace App\Modules\RecycleBin\Presentation\API\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\RecycleBin\Application\Actions\GetRecycleBinStatsAction;
use App\Modules\RecycleBin\Presentation\API\Requests\RecycleBinStatsRequest;
use App\Shared\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;

class RecycleBinStatsController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly GetRecycleBinStatsAction $getRecycleBinStatsAction,
    ) {}

    public function __invoke(RecycleBinStatsRequest $request): JsonResponse
    {
        /** @var User|null $actor */
        $actor = $request->user();
        $rawDepartmentId = $request->validated('department_id');
        $departmentId = $rawDepartmentId !== null ? (int) $rawDepartmentId : null;

        $stats = $this->getRecycleBinStatsAction->execute($actor, $departmentId);

        return $this->success(
            data: $stats->toArray(),
            message: 'تم جلب إحصائيات سلة المحذوفات بنجاح.',
            statusCode: 200,
        );
    }
}
