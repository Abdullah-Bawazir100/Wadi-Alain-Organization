<?php

namespace App\Modules\Users\Presentation\API\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Users\Application\Actions\GetUserStatsAction;
use App\Shared\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;

class UserStatsController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly GetUserStatsAction $getUserStatsAction,
    ) {}

    public function __invoke(): JsonResponse
    {
        $stats = $this->getUserStatsAction->execute();

        return $this->success(
            data: $stats->toArray(),
            message: 'تم جلب إحصائيات المستخدمين بنجاح.',
            statusCode: 200
        );
    }
}
