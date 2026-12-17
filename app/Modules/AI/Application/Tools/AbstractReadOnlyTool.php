<?php

namespace App\Modules\AI\Application\Tools;

use App\Models\User;
use App\Modules\Identity\Domain\Enums\SystemPermission;
use App\Modules\Identity\Domain\Services\SuperAdminGuard;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Throwable;

abstract class AbstractReadOnlyTool implements Tool
{
    protected ?User $actor = null;

    abstract public function name(): string;

    /**
     * Bind the authenticated user for this tool instance without mutating shared container state.
     */
    public function forActor(User $actor): static
    {
        $clone = clone $this;
        $clone->actor = $actor;

        return $clone;
    }

    /**
     * Determine whether the given actor is permitted to invoke this tool at all.
     */
    public function isAvailableFor(User $actor): bool
    {
        return true;
    }

    protected function requireActor(): User
    {
        if (! $this->actor instanceof User || ! $this->actor->exists) {
            throw new \RuntimeException('لم يتم تحديد المستخدم المصرح له لتنفيذ الأداة.');
        }

        if (! $this->actor->is_active) {
            throw new \RuntimeException('حساب المستخدم غير مفعل.');
        }

        return $this->actor;
    }

    protected function hasPermission(User $actor, SystemPermission $permission): bool
    {
        if ((new SuperAdminGuard)->isSuperAdmin($actor)) {
            return true;
        }

        return $actor->hasPermissionTo($permission->value, SystemPermission::GUARD);
    }

    /**
     * Execute a read-only tool handler with standard validation and error serialization.
     *
     * @param  callable(User): array<string, mixed>  $callback
     */
    protected function executeSafely(Request $request, array $rules, callable $callback): string
    {
        try {
            $actor = $this->requireActor();

            if ($rules !== []) {
                $request->validate($rules);
            }

            return $this->encodeJson([
                'ok' => true,
                ...$callback($actor),
            ]);
        } catch (ValidationException $exception) {
            return $this->encodeJson([
                'ok' => false,
                'error' => 'مدخلات الأداة غير صالحة.',
                'validation_errors' => $exception->errors(),
            ]);
        } catch (Throwable $exception) {
            return $this->encodeJson([
                'ok' => false,
                'error' => $exception->getMessage() !== '' ? $exception->getMessage() : 'تعذر تنفيذ الأداة.',
            ]);
        }
    }

    /**
     * @return array{ok: false, error: string, required_permission: string}
     */
    protected function permissionDeniedPayload(SystemPermission $permission): array
    {
        return [
            'ok' => false,
            'error' => 'ليس لديك الصلاحية المطلوبة للوصول إلى هذه البيانات.',
            'required_permission' => $permission->value,
        ];
    }

    protected function permissionDenied(SystemPermission $permission): string
    {
        return $this->encodeJson($this->permissionDeniedPayload($permission));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function encodeJson(array $payload): string
    {
        return json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{"ok":false}';
    }

    protected function clampPerPage(mixed $value, int $default = 10, int $max = 20): int
    {
        if (! is_numeric($value)) {
            return $default;
        }

        return max(1, min($max, (int) $value));
    }
}
