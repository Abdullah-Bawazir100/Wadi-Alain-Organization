<?php

namespace App\Modules\Users\Presentation\API\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Auth\Domain\Services\UserDepartmentAccessGuard;
use App\Modules\Users\Application\Actions\ActivateUserAction;
use App\Modules\Users\Application\Actions\CreateUserAction;
use App\Modules\Users\Application\Actions\DeactivateUserAction;
use App\Modules\Users\Application\Actions\FindUserByIdAction;
use App\Modules\Users\Application\Actions\GetUsersAction;
use App\Modules\Users\Application\Actions\ServeUserImageAction;
use App\Modules\Users\Application\Actions\UpdateUserAction;
use App\Modules\Users\Application\Actions\UpdateUserDepartmentStatusAction;
use App\Modules\Users\Application\DTOs\CreateUserDTO;
use App\Modules\Users\Application\DTOs\UpdateUserDepartmentStatusDTO;
use App\Modules\Users\Application\DTOs\UpdateUserDTO;
use App\Modules\Users\Application\DTOs\UserFilterDTO;
use App\Modules\Users\Presentation\API\Requests\IndexUserRequest;
use App\Modules\Users\Presentation\API\Requests\StoreUserRequest;
use App\Modules\Users\Presentation\API\Requests\UpdateUserDepartmentStatusRequest;
use App\Modules\Users\Presentation\API\Requests\UpdateUserRequest;
use App\Modules\Users\Presentation\API\Resources\UserResource;
use App\Shared\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UserController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly GetUsersAction $getUsersAction,
        private readonly FindUserByIdAction $findUserByIdAction,
        private readonly CreateUserAction $createUserAction,
        private readonly UpdateUserAction $updateUserAction,
        private readonly DeactivateUserAction $deactivateUserAction,
        private readonly ActivateUserAction $activateUserAction,
        private readonly UpdateUserDepartmentStatusAction $updateUserDepartmentStatusAction,
        private readonly ServeUserImageAction $serveUserImageAction,
        private readonly UserDepartmentAccessGuard $userDepartmentAccessGuard = new UserDepartmentAccessGuard,
    ) {}

    public function index(IndexUserRequest $request): JsonResponse
    {
        $filter = UserFilterDTO::fromArray($request->validated());

        if ($filter->departmentId !== null) {
            $this->userDepartmentAccessGuard->assertCanAccessDepartment($request->user(), $filter->departmentId);
        }

        $users = $this->getUsersAction->execute($filter);

        return $this->paginated(
            paginator: $users,
            resourceClass: UserResource::class,
            message: 'تم جلب المستخدمين بنجاح.',
            statusCode: 200
        );
    }

    public function active(IndexUserRequest $request): JsonResponse
    {
        $filter = UserFilterDTO::fromArray([
            ...$request->validated(),
            'status' => UserFilterDTO::STATUS_ACTIVE,
        ]);

        if ($filter->departmentId !== null) {
            $this->userDepartmentAccessGuard->assertCanAccessDepartment($request->user(), $filter->departmentId);
        }

        $users = $this->getUsersAction->execute($filter);

        return $this->paginated(
            paginator: $users,
            resourceClass: UserResource::class,
            message: 'تم جلب المستخدمين النشطين بنجاح.',
            statusCode: 200
        );
    }

    public function inactive(IndexUserRequest $request): JsonResponse
    {
        $filter = UserFilterDTO::fromArray([
            ...$request->validated(),
            'status' => UserFilterDTO::STATUS_INACTIVE,
        ]);

        if ($filter->departmentId !== null) {
            $this->userDepartmentAccessGuard->assertCanAccessDepartment($request->user(), $filter->departmentId);
        }

        $users = $this->getUsersAction->execute($filter);

        return $this->paginated(
            paginator: $users,
            resourceClass: UserResource::class,
            message: 'تم جلب المستخدمين الموقفين بنجاح.',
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

    public function image(int $user): StreamedResponse
    {
        return $this->serveUserImageAction->execute($user);
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        $dto = CreateUserDTO::fromArray($request->validated());
        $result = $this->createUserAction->execute($dto, $request->user());

        return $this->success(
            data: [
                'user' => new UserResource($result->user),
                'temporary_password' => $result->temporaryPassword,
                'credentials_email_queued' => $result->credentialsEmailQueued,
            ],
            message: 'تم إنشاء المستخدم بنجاح.',
            statusCode: 201
        );
    }

    public function update(int $user, UpdateUserRequest $request): JsonResponse
    {
        $dto = UpdateUserDTO::fromArray($request->validated());
        $updatedUser = $this->updateUserAction->execute(
            id: $user,
            dto: $dto,
            actorId: $request->user()?->id,
            attemptedStatusChange: $request->has('is_active'),
            actor: $request->user(),
        );

        return $this->success(
            data: new UserResource($updatedUser),
            message: 'تم تحديث بيانات المستخدم بنجاح.',
            statusCode: 200
        );
    }

    public function destroy(int $user, Request $request): JsonResponse
    {
        $deactivatedUser = $this->deactivateUserAction->execute($user, $request->user()?->id, $request->user());

        return $this->success(
            data: new UserResource($deactivatedUser),
            message: 'تم إيقاف المستخدم بنجاح.',
            statusCode: 200
        );
    }

    public function activate(int $user, Request $request): JsonResponse
    {
        $activatedUser = $this->activateUserAction->execute($user, $request->user()?->id);

        return $this->success(
            data: new UserResource($activatedUser),
            message: 'تم تفعيل المستخدم بنجاح.',
            statusCode: 200
        );
    }

    public function updateDepartmentStatus(UpdateUserDepartmentStatusRequest $request): JsonResponse
    {
        $dto = UpdateUserDepartmentStatusDTO::fromArray($request->validated());
        $updatedUser = $this->updateUserDepartmentStatusAction->execute(
            dto: $dto,
            actorId: $request->user()?->id,
            actor: $request->user(),
        );

        return $this->success(
            data: new UserResource($updatedUser),
            message: $dto->active
                ? 'تم تفعيل المستخدم داخل القسم بنجاح.'
                : 'تم إيقاف المستخدم داخل القسم بنجاح.',
            statusCode: 200
        );
    }
}
