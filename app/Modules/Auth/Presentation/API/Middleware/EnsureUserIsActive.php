<?php

namespace App\Modules\Auth\Presentation\API\Middleware;

use App\Models\User;
use App\Modules\Auth\Domain\Services\UserDepartmentAccessGuard;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    public function __construct(
        private readonly UserDepartmentAccessGuard $userDepartmentAccessGuard = new UserDepartmentAccessGuard,
    ) {}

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

        if ($user instanceof User) {
            $this->userDepartmentAccessGuard->assertHasActiveDepartmentAccess($user);
        }

        return $next($request);
    }
}
