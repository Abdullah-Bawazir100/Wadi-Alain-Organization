<?php

namespace App\Modules\AI\Application\Tools;

use App\Modules\AI\Application\Services\ContextService;
use App\Modules\Identity\Domain\Enums\SystemPermission;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;

class GetCurrentUserTool extends AbstractReadOnlyTool
{
    public function __construct(
        private readonly ContextService $contextService,
    ) {}

    public function name(): string
    {
        return 'get_current_user';
    }

    public function description(): string
    {
        return 'Retrieve the authenticated user profile, assigned roles, departments (with active status), and effective system permissions.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }

    public function handle(Request $request): string
    {
        return $this->executeSafely($request, [], function ($actor): array {
            $context = $this->contextService->buildUserContext($actor);

            $permissionDetails = array_map(
                static function (string $permissionName): array {
                    $enum = SystemPermission::tryFrom($permissionName);

                    return [
                        'name' => $permissionName,
                        'label' => $enum?->label() ?? $permissionName,
                        'group' => $enum?->group() ?? 'general',
                    ];
                },
                (array) ($context['permissions'] ?? []),
            );

            return [
                'user' => [
                    'id' => (int) $actor->id,
                    'name' => (string) $actor->name,
                    'user_name' => (string) $actor->user_name,
                    'email' => (string) $actor->email,
                    'phone' => $actor->phone,
                    'is_active' => (bool) $actor->is_active,
                    'last_login_at' => $actor->last_login_at?->toISOString(),
                    'created_at' => $actor->created_at?->toISOString(),
                    'is_super_admin' => (bool) ($context['is_super_admin'] ?? false),
                    'roles' => $context['roles'] ?? [],
                    'departments' => $context['departments'] ?? [],
                    'permissions' => $permissionDetails,
                ],
            ];
        });
    }
}
