<?php

namespace App\Modules\Identity\Presentation\API\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Application\Actions\CreateRoleAction;
use App\Modules\Identity\Application\Actions\DeleteRoleAction;
use App\Modules\Identity\Application\Actions\FindRoleByIdAction;
use App\Modules\Identity\Application\Actions\GetRolesAction;
use App\Modules\Identity\Application\Actions\UpdateRoleAction;
use App\Modules\Identity\Application\DTOs\CreateRoleDTO;
use App\Modules\Identity\Application\DTOs\RoleFilterDTO;
use App\Modules\Identity\Application\DTOs\UpdateRoleDTO;
use App\Modules\Identity\Presentation\API\Requests\IndexRoleRequest;
use App\Modules\Identity\Presentation\API\Requests\StoreRoleRequest;
use App\Modules\Identity\Presentation\API\Requests\UpdateRoleRequest;
use App\Modules\Identity\Presentation\API\Resources\RoleResource;
use App\Shared\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;

class RoleController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly GetRolesAction $getRolesAction,
        private readonly FindRoleByIdAction $findRoleByIdAction,
        private readonly CreateRoleAction $createRoleAction,
        private readonly UpdateRoleAction $updateRoleAction,
        private readonly DeleteRoleAction $deleteRoleAction,
    ) {}

    public function index(IndexRoleRequest $request): JsonResponse
    {
        $filter = RoleFilterDTO::fromArray($request->validated());
        $roles = $this->getRolesAction->execute($filter);

        return $this->paginated(
            paginator: $roles,
            resourceClass: RoleResource::class,
            message: 'تم جلب الأدوار بنجاح.',
            statusCode: 200
        );
    }

    public function show(int $role): JsonResponse
    {
        $found = $this->findRoleByIdAction->execute($role);

        return $this->success(
            data: new RoleResource($found),
            message: 'تم جلب بيانات الدور بنجاح.',
            statusCode: 200
        );
    }

    public function store(StoreRoleRequest $request): JsonResponse
    {
        $dto = CreateRoleDTO::fromArray($request->validated());
        $role = $this->createRoleAction->execute($dto);

        return $this->success(
            data: new RoleResource($role),
            message: 'تم إنشاء الدور بنجاح.',
            statusCode: 201
        );
    }

    public function update(int $role, UpdateRoleRequest $request): JsonResponse
    {
        $dto = UpdateRoleDTO::fromArray($request->validated());
        $updated = $this->updateRoleAction->execute($role, $dto);

        return $this->success(
            data: new RoleResource($updated),
            message: 'تم تحديث بيانات الدور بنجاح.',
            statusCode: 200
        );
    }

    public function destroy(int $role): JsonResponse
    {
        $this->deleteRoleAction->execute($role);

        return $this->success(
            data: null,
            message: 'تم حذف الدور بنجاح.',
            statusCode: 200
        );
    }
}
