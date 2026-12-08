<?php

namespace App\Modules\Departments\Presentation\API\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Departments\Application\Actions\ActivateDepartmentAction;
use App\Modules\Departments\Application\Actions\CreateDepartmentAction;
use App\Modules\Departments\Application\Actions\DeactivateDepartmentAction;
use App\Modules\Departments\Application\Actions\FindDepartmentByIdAction;
use App\Modules\Departments\Application\Actions\GetDepartmentsAction;
use App\Modules\Departments\Application\Actions\UpdateDepartmentAction;
use App\Modules\Departments\Application\DTOs\CreateDepartmentDTO;
use App\Modules\Departments\Application\DTOs\DepartmentFilterDTO;
use App\Modules\Departments\Application\DTOs\UpdateDepartmentDTO;
use App\Modules\Departments\Presentation\API\Requests\ActivateDepartmentRequest;
use App\Modules\Departments\Presentation\API\Requests\IndexDepartmentRequest;
use App\Modules\Departments\Presentation\API\Requests\StoreDepartmentRequest;
use App\Modules\Departments\Presentation\API\Requests\UpdateDepartmentRequest;
use App\Modules\Departments\Presentation\API\Resources\DepartmentResource;
use App\Shared\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DepartmentController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly CreateDepartmentAction $createDepartmentAction,
        private readonly FindDepartmentByIdAction $findDepartmentByIdAction,
        private readonly GetDepartmentsAction $getDepartmentsAction,
        private readonly UpdateDepartmentAction $updateDepartmentAction,
        private readonly DeactivateDepartmentAction $deactivateDepartmentAction,
        private readonly ActivateDepartmentAction $activateDepartmentAction,
    ) {}

    public function index(IndexDepartmentRequest $request): JsonResponse
    {
        $filter = DepartmentFilterDTO::fromArray($request->validated());
        $departments = $this->getDepartmentsAction->execute($filter);

        return $this->paginated(
            paginator: $departments,
            resourceClass: DepartmentResource::class,
            message: 'تم جلب الأقسام النشطة بنجاح.',
            statusCode: 200
        );
    }

    public function inactive(IndexDepartmentRequest $request): JsonResponse
    {
        $filter = DepartmentFilterDTO::fromArray([
            ...$request->validated(),
            'status' => DepartmentFilterDTO::STATUS_INACTIVE,
        ]);
        $departments = $this->getDepartmentsAction->execute($filter);

        return $this->paginated(
            paginator: $departments,
            resourceClass: DepartmentResource::class,
            message: 'تم جلب الأقسام غير النشطة بنجاح.',
            statusCode: 200
        );
    }

    public function store(StoreDepartmentRequest $request): JsonResponse
    {
        $dto = CreateDepartmentDTO::fromArray($request->validated());
        $department = $this->createDepartmentAction->execute($dto, $request->user());

        return $this->success(
            data: new DepartmentResource($department),
            message: 'تم إنشاء القسم وفتح المجلد الخاص به في الأرشيف بنجاح.',
            statusCode: 201
        );
    }

    public function show(int $department, Request $request): JsonResponse
    {
        $foundDepartment = $this->findDepartmentByIdAction->execute($department, $request->user());

        return $this->success(
            data: new DepartmentResource($foundDepartment),
            message: 'تم جلب القسم بنجاح.',
            statusCode: 200
        );
    }

    public function update(int $department, UpdateDepartmentRequest $request): JsonResponse
    {
        $dto = UpdateDepartmentDTO::fromArray($request->validated());
        $updatedDepartment = $this->updateDepartmentAction->execute($department, $dto, $request->user());

        return $this->success(
            data: new DepartmentResource($updatedDepartment),
            message: 'تم تحديث بيانات القسم بنجاح.',
            statusCode: 200
        );
    }

    public function destroy(int $department, Request $request): JsonResponse
    {
        $result = $this->deactivateDepartmentAction->execute(
            id: $department,
            confirm: $request->boolean('confirm'),
            actorId: $request->user()?->id,
            actor: $request->user(),
        );

        $message = $result->deactivatedUsersCount > 0
            ? "تم إيقاف القسم وإيقاف {$result->deactivatedUsersCount} موظف تابع له بنجاح."
            : 'تم إيقاف القسم بنجاح.';

        return $this->success(
            data: new DepartmentResource($result->department),
            message: $message,
            statusCode: 200
        );
    }

    public function deactivate(int $department, Request $request): JsonResponse
    {
        $result = $this->deactivateDepartmentAction->execute(
            id: $department,
            confirm: $request->boolean('confirm'),
            actorId: $request->user()?->id,
            actor: $request->user(),
        );

        $message = $result->deactivatedUsersCount > 0
            ? "تم إيقاف القسم وإيقاف {$result->deactivatedUsersCount} موظف تابع له بنجاح."
            : 'تم إيقاف القسم بنجاح.';

        return $this->success(
            data: new DepartmentResource($result->department),
            message: $message,
            statusCode: 200
        );
    }

    public function activate(int $department, ActivateDepartmentRequest $request): JsonResponse
    {
        $result = $this->activateDepartmentAction->execute(
            id: $department,
            activateUsers: $request->shouldActivateUsers(),
            actor: $request->user(),
        );

        $message = $result->activatedUsersCount > 0
            ? "تم تفعيل القسم وتفعيل {$result->activatedUsersCount} موظف تابع له بنجاح."
            : 'تم تفعيل القسم بنجاح.';

        return $this->success(
            data: new DepartmentResource($result->department),
            message: $message,
            statusCode: 200
        );
    }
}
