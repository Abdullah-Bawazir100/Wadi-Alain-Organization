<?php

namespace App\Modules\Auth\Presentation\API\Middleware;

use App\Modules\Auth\Application\Actions\VerifyPasswordResetOtpAction;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (
            $user !== null
            && $user->currentAccessToken() !== null
            && $user->tokenCan(VerifyPasswordResetOtpAction::RESET_PASSWORD_ABILITY)
            && ! $user->tokenCan('*')
        ) {
            return response()->json([
                'success' => false,
                'message' => 'هذا التوكن مؤقت ومخصص فقط لتحديث كلمة المرور.',
                'errors' => [
                    'code' => 'PASSWORD_RESET_TOKEN_RESTRICTED',
                ],
            ], 403, [], JSON_UNESCAPED_UNICODE);
        }

        if ($user !== null && ($user->must_change_password || ($user->currentAccessToken() !== null && ! $user->tokenCan('*')))) {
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
