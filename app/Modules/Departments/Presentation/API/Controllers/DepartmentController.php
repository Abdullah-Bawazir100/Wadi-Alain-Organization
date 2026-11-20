<?php

namespace App\Modules\Departments\Presentation\API\Controllers;
use App\Http\Controllers\Controller;
use App\Http\Requests\Department\StoreDepartmentRequest;
use App\Http\Requests\Department\UpdateDepartmentRequest;
use App\Modules\Departments\Application\Actions\CreateDepartmentAction;
use App\Modules\Departments\Application\Actions\DeactivateDepartmentAction;
use App\Modules\Departments\Application\Actions\FindDepartmentByIdAction;
use App\Modules\Departments\Application\Actions\GetAllActiveDepartmentsAction;
use App\Modules\Departments\Application\Actions\UpdateDepartmentAction;
use App\Modules\Departments\Application\DTOs\CreateDepartmentDTO;
use App\Modules\Departments\Domain\Exceptions\DepartmentAlreadyDeactivateException;
use App\Modules\Departments\Domain\Exceptions\DepartmentNotFoundException;
use App\Modules\Departments\Presentation\API\Resources\DepartmentResource;
use App\Shared\Traits\ApiResponseTrait;

class DepartmentController extends Controller
{
    use ApiResponseTrait;
    public function __construct(
        private readonly CreateDepartmentAction $createDepartmentAction,
        private FindDepartmentByIdAction $findDepartmentByIdAction,
        private GetAllActiveDepartmentsAction $getAllActiveDepartmentsAction,
        private UpdateDepartmentAction $updateDepartmentAction,
        private DeactivateDepartmentAction $deactivateDepartmentAction
    )
    {}

    public function index()
    {
        $departments = $this->getAllActiveDepartmentsAction->execute();

        return $this->success(
            data: DepartmentResource::collection($departments)->resolve(request()),
            message: 'تم جلب الأقسام بنجاح.',
            statusCode: 200
        );
    }

    public function update(int $id , UpdateDepartmentRequest $request)
    {
        try{
            $department = $this->updateDepartmentAction->execute($id , $request->validated());
            return $this->success(
                data: new DepartmentResource($department),
                message: 'تم تحديث بيانات القسم بنجاح.',
                statusCode: 201
            );
        } catch(DepartmentNotFoundException $exception) {
            return $this->error(
                message: $exception->getMessage(),
                statusCode: $exception->getCode()
            );
        }
    }

    public function store(StoreDepartmentRequest $request)
    {
        $dto = CreateDepartmentDTO::fromArray($request->validated());
        $department = $this->createDepartmentAction->execute($dto);
        return $this->success(
            data: new DepartmentResource($department),
            message: 'تم إنشاء القسم بنجاح.',
            statusCode: 201
        );
    }

    public function show(int $id)
    {
        try{
            $department = $this->findDepartmentByIdAction->execute($id);
            return $this->success(
                data: new DepartmentResource($department),
                message: 'تم جلب القسم بنجاح.',
                statusCode: 200
            );
        } catch(DepartmentNotFoundException $exception) {
            return $this->error(
                message: $exception->getMessage(),
                statusCode: $exception->getCode()
            );
        }
    }

    public function destroy(int $id)
    {
        try{
            $department = $this->deactivateDepartmentAction->execute($id);
            return $this->success(
                data: new DepartmentResource($department),
                message: 'تم إيقاف القسم بنجاح.',
                statusCode: 201
            );

        } catch(DepartmentNotFoundException $exception) {
            return $this->error(
                message: $exception->getMessage(),
                statusCode: $exception->getCode()
            );
        } catch(DepartmentAlreadyDeactivateException $e) {
            return $this->error(
                message: $e->getMessage(),
                statusCode: $e->getCode()
            );
        }
    }
}
