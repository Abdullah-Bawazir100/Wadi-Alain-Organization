<?php

namespace App\Modules\Auth\Presentation\API\Middleware;

use App\Modules\Auth\Application\Actions\VerifyPasswordResetOtpAction;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCanUpdatePassword
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        $isPasswordResetToken = $user->currentAccessToken() !== null
            && $user->tokenCan(VerifyPasswordResetOtpAction::RESET_PASSWORD_ABILITY)
            && ! $user->tokenCan('*');

        if ($isPasswordResetToken) {
            return $next($request);
        }

        if ($user->must_change_password || ($user->currentAccessToken() !== null && ! $user->tokenCan('*'))) {
            return response()->json([
                'success' => false,
                'message' => 'يجب تغيير كلمة المرور الافتراضية قبل الدخول إلى النظام.',
                'errors' => [
                    'code' => 'PASSWORD_CHANGE_REQUIRED',
                ],
            ], 403, [], JSON_UNESCAPED_UNICODE);
        }

        return $next($request);
    }
}
