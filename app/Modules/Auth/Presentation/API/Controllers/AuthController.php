<?php

namespace App\Modules\Auth\Presentation\API\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Auth\Application\Actions\ChangePasswordAction;
use App\Modules\Auth\Application\Actions\LoginAction;
use App\Modules\Auth\Application\Actions\LogoutAction;
use App\Modules\Auth\Application\Actions\UpdateProfilePasswordAction;
use App\Modules\Auth\Application\DTOs\ChangePasswordDTO;
use App\Modules\Auth\Application\DTOs\LoginDTO;
use App\Modules\Auth\Application\DTOs\LogoutDTO;
use App\Modules\Auth\Application\DTOs\UpdateProfilePasswordDTO;
use App\Modules\Auth\Presentation\API\Requests\ChangePasswordRequest;
use App\Modules\Auth\Presentation\API\Requests\LoginRequest;
use App\Modules\Auth\Presentation\API\Requests\LogoutRequest;
use App\Modules\Auth\Presentation\API\Requests\UpdateProfilePasswordRequest;
use App\Modules\Users\Presentation\API\Resources\UserResource;
use App\Shared\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly LoginAction $loginAction,
        private readonly ChangePasswordAction $changePasswordAction,
        private readonly UpdateProfilePasswordAction $updateProfilePasswordAction,
        private readonly LogoutAction $logoutAction,
    ) {}

    public function login(LoginRequest $request): JsonResponse
    {
        $dto = LoginDTO::fromArray($request->validated(), $request->ip());
        $result = $this->loginAction->execute($dto);
        $mustChangePassword = (bool) $result->user->must_change_password;

        return $this->success(
            data: [
                'token' => $result->token,
                'token_type' => $result->tokenType,
                'must_change_password' => $mustChangePassword,
                'user' => new UserResource($result->user),
            ],
            message: $mustChangePassword
                ? 'يجب تغيير كلمة المرور الافتراضية وتحديث البريد الإلكتروني قبل الدخول إلى النظام.'
                : 'تم تسجيل الدخول بنجاح.',
            statusCode: 200
        );
    }

    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $dto = ChangePasswordDTO::fromArray($request->validated(), $request->ip());
        $result = $this->changePasswordAction->execute($user, $dto);

        return $this->success(
            data: [
                'token' => $result->token,
                'token_type' => $result->tokenType,
                'must_change_password' => false,
                'user' => new UserResource($result->user),
            ],
            message: 'تم تغيير كلمة المرور البريد الإلكتروني بنجاح. يمكنك الآن استخدام النظام.',
            statusCode: 200
        );
    }

    public function logout(LogoutRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $dto = LogoutDTO::fromArray($request->validated(), $request->ip());
        $this->logoutAction->execute($user, $dto);

        return $this->success(
            data: null,
            message: $dto->allDevices
                ? 'تم تسجيل الخروج من جميع الأجهزة بنجاح.'
                : 'تم تسجيل الخروج بنجاح.',
            statusCode: 200
        );
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user()->load(['departments', 'roles.permissions', 'permissions']);

        return $this->success(
            data: new UserResource($user),
            message: 'تم جلب بيانات المستخدم بنجاح.',
            statusCode: 200
        );
    }

    public function updatePassword(UpdateProfilePasswordRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $dto = UpdateProfilePasswordDTO::fromArray($request->validated(), $request->ip());
        $updatedUser = $this->updateProfilePasswordAction->execute($user, $dto);

        return $this->success(
            data: new UserResource($updatedUser),
            message: 'تم تحديث كلمة المرور بنجاح.',
            statusCode: 200
        );
    }
}
