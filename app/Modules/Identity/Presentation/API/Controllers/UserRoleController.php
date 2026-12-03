<?php

namespace App\Modules\Identity\Presentation\API\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Application\Actions\AssignCustomUserPermissionsAction;
use App\Modules\Identity\Application\Actions\SyncUserRolesAction;
use App\Modules\Identity\Presentation\API\Requests\AssignCustomUserPermissionsRequest;
use App\Modules\Identity\Presentation\API\Requests\AssignRoleTemplateRequest;
use App\Modules\Identity\Presentation\API\Requests\SyncUserRolesRequest;
use App\Modules\Users\Presentation\API\Resources\UserResource;
use App\Shared\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;

class UserRoleController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly SyncUserRolesAction $syncUserRolesAction,
        private readonly AssignCustomUserPermissionsAction $assignCustomUserPermissionsAction,
    ) {}

    public function update(int $user, SyncUserRolesRequest $request): JsonResponse
    {
        /** @var list<int> $roleIds */
        $roleIds = array_values(array_unique(array_map('intval', $request->validated('role_ids'))));

        $updatedUser = $this->syncUserRolesAction->execute(
            userId: $user,
            roleIds: $roleIds,
            actorId: $request->user()?->id,
            actor: $request->user(),
        );

        return $this->success(
            data: new UserResource($updatedUser),
            message: 'تم تحديث أدوار المستخدم بنجاح.',
            statusCode: 200
        );
    }

    public function assignTemplate(AssignRoleTemplateRequest $request): JsonResponse
    {
        $updatedUsers = $this->syncUserRolesAction->executeMany(
            userIds: $request->resolvedUserIds(),
            roleIds: $request->resolvedRoleIds(),
            actorId: $request->user()?->id,
            actor: $request->user(),
        );

        return $this->success(
            data: UserResource::collection($updatedUsers)->resolve($request),
            message: 'تم إسناد قوالب الصلاحيات بنجاح.',
            statusCode: 200
        );
    }

    public function assignCustom(AssignCustomUserPermissionsRequest $request): JsonResponse
    {
        $validated = $request->validated();

        /** @var list<string> $permissions */
        $permissions = array_values(array_unique(array_map('strval', $validated['permissions'])));

        $updatedUser = $this->assignCustomUserPermissionsAction->execute(
            userId: (int) $validated['user_id'],
            roleName: (string) $validated['role'],
            permissions: $permissions,
            actorId: $request->user()?->id,
            actor: $request->user(),
        );

        return $this->success(
            data: new UserResource($updatedUser),
            message: 'تم تخصيص الدور والصلاحيات للمستخدم بنجاح.',
            statusCode: 200
        );
    }
}
