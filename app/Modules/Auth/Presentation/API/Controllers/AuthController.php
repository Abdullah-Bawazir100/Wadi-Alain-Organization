<?php

namespace App\Modules\Auth\Presentation\API\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Auth\Application\Actions\ChangePasswordAction;
use App\Modules\Auth\Application\Actions\LoginAction;
use App\Modules\Auth\Application\Actions\LogoutAction;
use App\Modules\Auth\Application\Actions\SendPasswordResetOtpAction;
use App\Modules\Auth\Application\Actions\UpdateProfileAction;
use App\Modules\Auth\Application\Actions\UpdateProfilePasswordAction;
use App\Modules\Auth\Application\Actions\VerifyPasswordResetOtpAction;
use App\Modules\Auth\Application\DTOs\ChangePasswordDTO;
use App\Modules\Auth\Application\DTOs\LoginDTO;
use App\Modules\Auth\Application\DTOs\LogoutDTO;
use App\Modules\Auth\Application\DTOs\SendPasswordResetOtpDTO;
use App\Modules\Auth\Application\DTOs\SendPasswordResetOtpResultDTO;
use App\Modules\Auth\Application\DTOs\UpdateProfileDTO;
use App\Modules\Auth\Application\DTOs\UpdateProfilePasswordDTO;
use App\Modules\Auth\Application\DTOs\VerifyPasswordResetOtpDTO;
use App\Modules\Auth\Presentation\API\Requests\ChangePasswordRequest;
use App\Modules\Auth\Presentation\API\Requests\ForgotPasswordRequest;
use App\Modules\Auth\Presentation\API\Requests\LoginRequest;
use App\Modules\Auth\Presentation\API\Requests\LogoutRequest;
use App\Modules\Auth\Presentation\API\Requests\UpdateProfilePasswordRequest;
use App\Modules\Auth\Presentation\API\Requests\UpdateProfileRequest;
use App\Modules\Auth\Presentation\API\Requests\VerifyPasswordResetOtpRequest;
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
        private readonly UpdateProfileAction $updateProfileAction,
        private readonly UpdateProfilePasswordAction $updateProfilePasswordAction,
        private readonly SendPasswordResetOtpAction $sendPasswordResetOtpAction,
        private readonly VerifyPasswordResetOtpAction $verifyPasswordResetOtpAction,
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

    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        $dto = SendPasswordResetOtpDTO::fromArray(
            data: $request->validated(),
            isResend: false,
            ipAddress: $request->ip(),
        );

        $result = $this->sendPasswordResetOtpAction->execute($dto);

        return $this->success(
            data: $this->formatOtpSentResponse($result),
            message: 'تم إرسال رمز التحقق المكون من 6 أرقام إلى بريدك الإلكتروني.',
            statusCode: 200
        );
    }

    public function resendOtp(ForgotPasswordRequest $request): JsonResponse
    {
        $dto = SendPasswordResetOtpDTO::fromArray(
            data: $request->validated(),
            isResend: true,
            ipAddress: $request->ip(),
        );

        $result = $this->sendPasswordResetOtpAction->execute($dto);

        return $this->success(
            data: $this->formatOtpSentResponse($result),
            message: 'تم إعادة إرسال رمز التحقق إلى بريدك الإلكتروني.',
            statusCode: 200
        );
    }

    public function verifyOtp(VerifyPasswordResetOtpRequest $request): JsonResponse
    {
        $dto = VerifyPasswordResetOtpDTO::fromArray(
            data: $request->validated(),
            ipAddress: $request->ip(),
        );

        $result = $this->verifyPasswordResetOtpAction->execute($dto);

        return $this->success(
            data: [
                'reset_token' => $result->resetToken,
                'token_type' => $result->tokenType,
                'expires_in_seconds' => $result->expiresInSeconds,
            ],
            message: 'تم التحقق من الرمز بنجاح. يمكنك الآن تعيين كلمة المرور الجديدة.',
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

    public function updateProfile(UpdateProfileRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $dto = UpdateProfileDTO::fromArray($request->validated(), $request->ip());
        $updatedUser = $this->updateProfileAction->execute($user, $dto);

        return $this->success(
            data: new UserResource($updatedUser),
            message: 'تم تحديث بيانات الملف الشخصي بنجاح.',
            statusCode: 200
        );
    }

    public function updatePassword(UpdateProfilePasswordRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $isResetFlow = $this->updateProfilePasswordAction->isPasswordResetToken($user);
        $dto = UpdateProfilePasswordDTO::fromArray($request->validated(), $request->ip());
        $updatedUser = $this->updateProfilePasswordAction->execute($user, $dto);

        return $this->success(
            data: new UserResource($updatedUser),
            message: $isResetFlow
                ? 'تم تحديث كلمة المرور بنجاح. يمكنك الآن تسجيل الدخول بكلمة المرور الجديدة.'
                : 'تم تحديث كلمة المرور بنجاح.',
            statusCode: 200
        );
    }

    /**
     * @return array<string, int|string>
     */
    private function formatOtpSentResponse(SendPasswordResetOtpResultDTO $result): array
    {
        return [
            'email' => $result->email,
            'expires_in_seconds' => $result->expiresInSeconds,
            'resend_after_seconds' => $result->resendAfterSeconds,
        ];
    }
}
