<?php

namespace App\Modules\Identity\Presentation\API\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Application\Actions\GetGroupedPermissionsAction;
use App\Shared\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;

class PermissionController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly GetGroupedPermissionsAction $getGroupedPermissionsAction,
    ) {}

    public function __invoke(): JsonResponse
    {
        $permissions = $this->getGroupedPermissionsAction->execute();

        return $this->success(
            data: $permissions,
            message: 'تم جلب الصلاحيات بنجاح.',
            statusCode: 200
        );
    }
}
