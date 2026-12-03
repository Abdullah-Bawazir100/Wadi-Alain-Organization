<?php

namespace App\Modules\Identity\Presentation\API\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Application\Actions\GetRoleStatsAction;
use App\Shared\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;

class RoleStatsController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly GetRoleStatsAction $getRoleStatsAction,
    ) {}

    public function __invoke(): JsonResponse
    {
        $stats = $this->getRoleStatsAction->execute();

        return $this->success(
            data: $stats->toArray(),
            message: 'تم جلب إحصائيات القوالب بنجاح.',
            statusCode: 200
        );
    }
}
