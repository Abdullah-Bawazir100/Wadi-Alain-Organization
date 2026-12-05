<?php

namespace App\Modules\Users\Presentation\API\Middleware;

use App\Modules\Identity\Domain\Enums\SystemPermission;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Symfony\Component\HttpFoundation\Response;

class AuthorizeUserImageAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->hasValidSignature() || $request->hasValidSignature(false)) {
            return $next($request);
        }

        $user = auth('sanctum')->user();

        if (
            $user !== null
            && $user->is_active
            && ! $user->must_change_password
            && ($user->currentAccessToken() === null || $user->tokenCan('*'))
            && ($user->id === (int) $request->route('user') || $user->can(SystemPermission::USERS_VIEW->value))
        ) {
            return $next($request);
        }

        throw new InvalidSignatureException;
    }
}
