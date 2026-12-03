<?php

namespace App\Modules\Auth\Presentation\API\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && ! $user->is_active) {
            return response()->json([
                'success' => false,
                'message' => 'الحساب موقف، يرجى التواصل مع الإدارة.',
                'errors' => [
                    'code' => 'ACCOUNT_DEACTIVATED',
                ],
            ], 403, [], JSON_UNESCAPED_UNICODE);
        }

        return $next($request);
    }
}
