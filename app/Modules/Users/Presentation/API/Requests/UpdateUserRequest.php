<?php

namespace App\Modules\Users\Presentation\API\Requests;

use App\Models\User;
use App\Modules\Identity\Domain\Enums\SystemPermission;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends BaseUserRequest
{
    protected function prepareForValidation(): void
    {
        ['normalized' => $normalized, 'trimmed_phone' => $trimmedPhone] = $this->normalizeCommonUserInputs();

        if (! isset($normalized['user_name']) && $this->has('user_name') && ($trimmedPhone === null || $trimmedPhone === '')) {
            $existingPhone = User::query()->whereKey((int) $this->route('user'))->value('phone');

            if (is_string($existingPhone) && trim($existingPhone) !== '') {
                $normalized['user_name'] = trim($existingPhone);
            }
        }

        if ($this->has('image') && ! $this->hasFile('image') && is_string($this->input('image'))) {
            $trimmedImage = mb_strtolower(trim($this->input('image')));

            if ($trimmedImage === '' || $trimmedImage === 'null') {
                $normalized['image'] = null;
            }
        }

        if ($this->has('remove_image') && is_string($this->input('remove_image'))) {
            $parsedRemoveImage = filter_var($this->input('remove_image'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

            if ($parsedRemoveImage !== null) {
                $normalized['remove_image'] = $parsedRemoveImage;
            }
        }

        if ($normalized !== []) {
            $this->merge($normalized);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $userId = $this->route('user');
        $targetUserId = (int) $userId;
        $modelHasRolesTable = (string) config('permission.table_names.model_has_roles', 'model_has_roles');
        $rolePivotKey = (string) (config('permission.column_names.role_pivot_key') ?: 'role_id');
        $modelMorphKey = (string) config('permission.column_names.model_morph_key', 'model_id');

        return [
            ...$this->sharedUserRules(),
            'name' => ['sometimes', 'string', 'max:255'],
            'phone' => [
                'sometimes',
                'string',
                'max:20',
                Rule::unique('users', 'phone')->ignore($userId),
            ],
            'user_name' => [
                'sometimes',
                'nullable',
                'string',
                'min:3',
                'max:100',
                Rule::unique('users', 'user_name')->ignore($userId),
            ],
            'email' => [
                'sometimes',
                'nullable',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($userId),
            ],
            'remove_image' => ['sometimes', 'boolean'],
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
            ...$this->sharedUserMessages(),
            'remove_image.boolean' => 'خيار حذف الصورة يجب أن يكون قيمة منطقية.',
        ];
    }
}
