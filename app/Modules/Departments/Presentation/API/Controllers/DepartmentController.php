<?php

namespace App\Modules\Departments\Presentation\API\Controllers;
use App\Http\Controllers\Controller;
use App\Http\Requests\Department\StoreDepartmentRequest;
use App\Modules\Departments\Application\Actions\CreateDepartmentAction;
use App\Modules\Departments\Application\DTOs\CreateDepartmentDTO;
use App\Modules\Departments\Presentation\API\Resources\DepartmentResource;
use App\Shared\Traits\ApiResponseTrait;

class DepartmentController extends Controller
{
    use ApiResponseTrait;
    public function __construct(
        private readonly CreateDepartmentAction $createDepartmentAction
    )
    {}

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
}
