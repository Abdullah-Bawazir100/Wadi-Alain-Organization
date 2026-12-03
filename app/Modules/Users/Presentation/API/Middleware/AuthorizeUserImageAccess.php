<?php

namespace App\Modules\Users\Presentation\API\Middleware;

use App\Models\User;
use App\Modules\Identity\Domain\Enums\SystemPermission;
use App\Modules\Identity\Domain\Services\DepartmentScopeResolver;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Symfony\Component\HttpFoundation\Response;

class AuthorizeUserImageAccess
{
    public function __construct(
        private readonly DepartmentScopeResolver $departmentScopeResolver = new DepartmentScopeResolver,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->hasValidSignature() || $request->hasValidSignature(false)) {
            return $next($request);
        }

        $user = auth('sanctum')->user();
        $targetUserId = (int) $request->route('user');

        if (
            $user instanceof User
            && $user->is_active
            && ! $user->must_change_password
            && ($user->currentAccessToken() === null || $user->tokenCan('*'))
        ) {
            if ($user->id === $targetUserId) {
                return $next($request);
            }

            if ($user->can(SystemPermission::USERS_VIEW->value)) {
                $scope = $this->departmentScopeResolver->resolveFor($user);

                if ($scope->isUnrestricted()) {
                    return $next($request);
                }

                if (! $scope->hasNoDepartments()) {
                    $sharesDepartment = User::query()
                        ->whereKey($targetUserId)
                        ->whereHas(
                            'departments',
                            static fn ($query) => $query->whereIn('departments.id', $scope->departmentIds ?? [])
                        )
                        ->exists();

                    if ($sharesDepartment) {
                        return $next($request);
                    }
                }
            }
        }

        throw new InvalidSignatureException;
    }
}
