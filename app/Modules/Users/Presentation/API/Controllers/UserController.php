<?php

namespace App\Modules\Users\Presentation\API\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Users\Application\Actions\ActivateUserAction;
use App\Modules\Users\Application\Actions\CreateUserAction;
use App\Modules\Users\Application\Actions\DeactivateUserAction;
use App\Modules\Users\Application\Actions\FindUserByIdAction;
use App\Modules\Users\Application\Actions\GetUsersAction;
use App\Modules\Users\Application\DTOs\CreateUserDTO;
use App\Modules\Users\Application\DTOs\UserFilterDTO;
use App\Modules\Users\Presentation\API\Requests\IndexUserRequest;
use App\Modules\Users\Presentation\API\Requests\StoreUserRequest;
use App\Modules\Users\Presentation\API\Resources\UserResource;
use App\Shared\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly GetUsersAction $getUsersAction,
        private readonly FindUserByIdAction $findUserByIdAction,
        private readonly CreateUserAction $createUserAction,
        private readonly DeactivateUserAction $deactivateUserAction,
        private readonly ActivateUserAction $activateUserAction,
    ) {}

    public function index(IndexUserRequest $request): JsonResponse
    {
        $filter = UserFilterDTO::fromArray($request->validated());
        $users = $this->getUsersAction->execute($filter);

        return $this->paginated(
            paginator: $users,
            resourceClass: UserResource::class,
            message: 'تم جلب المستخدمين بنجاح.',
            statusCode: 200
        );
    }

    public function show(int $user): JsonResponse
    {
        $foundUser = $this->findUserByIdAction->execute($user);

        return $this->success(
            data: new UserResource($foundUser),
            message: 'تم جلب بيانات المستخدم بنجاح.',
            statusCode: 200
        );
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        $dto = CreateUserDTO::fromArray($request->validated());
        $result = $this->createUserAction->execute($dto);

        return $this->success(
            data: [
                'user' => new UserResource($result->user),
                'temporary_password' => $result->temporaryPassword,
            ],
            message: 'تم إنشاء المستخدم بنجاح.',
            statusCode: 201
        );
    }

    public function destroy(int $user, Request $request): JsonResponse
    {
        $deactivatedUser = $this->deactivateUserAction->execute($user, $request->user()?->id);

        return $this->success(
            data: new UserResource($deactivatedUser),
            message: 'تم إيقاف المستخدم بنجاح.',
            statusCode: 200
        );
    }

    public function activate(int $user): JsonResponse
    {
        $activatedUser = $this->activateUserAction->execute($user);

        return $this->success(
            data: new UserResource($activatedUser),
            message: 'تم تفعيل المستخدم بنجاح.',
            statusCode: 200
        );
    }
}
