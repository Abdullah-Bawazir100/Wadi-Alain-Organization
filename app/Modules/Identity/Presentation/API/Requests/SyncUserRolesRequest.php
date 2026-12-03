<?php

namespace App\Modules\Identity\Presentation\API\Requests;

use App\Models\User;
use App\Modules\Identity\Domain\Enums\SystemPermission;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SyncUserRolesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (! $this->has('role_ids')) {
            return;
        }

        $raw = $this->input('role_ids');

        if (is_int($raw)) {
            $this->merge(['role_ids' => [$raw]]);

            return;
        }

        if (! is_string($raw)) {
            return;
        }

        $trimmed = trim($raw);

        if ($trimmed === '') {
            $this->merge(['role_ids' => []]);

            return;
        }

        if (str_starts_with($trimmed, '[') && str_ends_with($trimmed, ']')) {
            $decoded = json_decode($trimmed, true);

            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                $this->merge(['role_ids' => $decoded]);

                return;
            }
        }

        if (preg_match('/^\d+(\s*,\s*\d+)*$/', $trimmed) === 1) {
            $this->merge([
                'role_ids' => array_map(
                    static fn (string $part): int => (int) trim($part),
                    explode(',', $trimmed)
                ),
            ]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $targetUserId = (int) $this->route('user');
        $modelHasRolesTable = (string) config('permission.table_names.model_has_roles', 'model_has_roles');
        $rolePivotKey = (string) (config('permission.column_names.role_pivot_key') ?: 'role_id');
        $modelMorphKey = (string) config('permission.column_names.model_morph_key', 'model_id');

        return [
            'role_ids' => ['present', 'array'],
            'role_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('roles', 'id')->where(
                    static function (Builder $query) use ($targetUserId, $modelHasRolesTable, $rolePivotKey, $modelMorphKey): void {
                        $query->where('guard_name', SystemPermission::GUARD)
                            ->where(static function (Builder $subQuery) use ($targetUserId, $modelHasRolesTable, $rolePivotKey, $modelMorphKey): void {
                                $subQuery->where('is_template', true)
                                    ->orWhereExists(static function (Builder $existsQuery) use ($targetUserId, $modelHasRolesTable, $rolePivotKey, $modelMorphKey): void {
                                        $existsQuery->selectRaw('1')
                                            ->from($modelHasRolesTable)
                                            ->whereColumn("{$modelHasRolesTable}.{$rolePivotKey}", 'roles.id')
                                            ->where("{$modelHasRolesTable}.{$modelMorphKey}", $targetUserId)
                                            ->where("{$modelHasRolesTable}.model_type", User::class);
                                    });
                            });
                    }
                ),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'role_ids.present' => 'قائمة الأدوار مطلوبة.',
            'role_ids.array' => 'الأدوار المحددة يجب أن تكون على شكل مصفوفة.',
            'role_ids.*.integer' => 'معرف الدور يجب أن يكون رقما صحيحا.',
            'role_ids.*.distinct' => 'لا يمكن تكرار نفس الدور أكثر من مرة.',
            'role_ids.*.exists' => 'أحد الأدوار المحددة غير موجود.',
        ];
    }
}
