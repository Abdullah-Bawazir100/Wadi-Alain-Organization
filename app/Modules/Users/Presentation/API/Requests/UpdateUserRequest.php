<?php

namespace App\Modules\Users\Presentation\API\Requests;

use App\Models\User;
use App\Modules\Identity\Domain\Enums\SystemPermission;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        if ($this->has('role_ids') && ! $this->user()?->can(SystemPermission::USERS_ASSIGN_ROLES->value)) {
            return false;
        }

        return true;
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        if ($this->has('name') && is_string($this->input('name'))) {
            $normalized['name'] = trim($this->input('name'));
        }

        $trimmedPhone = null;

        if ($this->has('phone') && is_string($this->input('phone'))) {
            $trimmedPhone = trim($this->input('phone'));
            $normalized['phone'] = $trimmedPhone;
        }

        if ($this->has('user_name') && is_string($this->input('user_name')) && trim($this->input('user_name')) !== '') {
            $normalized['user_name'] = trim($this->input('user_name'));
        } elseif ($trimmedPhone !== null && $trimmedPhone !== '') {
            $normalized['user_name'] = $trimmedPhone;
        } elseif ($this->has('user_name')) {
            $existingPhone = User::query()->whereKey((int) $this->route('user'))->value('phone');

            if (is_string($existingPhone) && trim($existingPhone) !== '') {
                $normalized['user_name'] = trim($existingPhone);
            }
        }

        if ($this->has('email') && is_string($this->input('email'))) {
            $trimmedEmail = trim($this->input('email'));
            $normalized['email'] = $trimmedEmail !== '' ? $trimmedEmail : null;
        }

        if ($this->has('department_ids')) {
            $parsedDepartments = $this->normalizeDepartmentIdsInput($this->input('department_ids'));

            if ($parsedDepartments !== null) {
                $normalized['department_ids'] = $parsedDepartments;
            }
        }

        if ($this->has('role_ids')) {
            $parsedRoles = $this->normalizeDepartmentIdsInput($this->input('role_ids'));

            if ($parsedRoles !== null) {
                $normalized['role_ids'] = $parsedRoles;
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
     * Normalize department_ids from JSON array, JSON-encoded string ("[1,2]"), comma-separated string ("1,2"), or single integer.
     *
     * @return array<int, mixed>|null
     */
    private function normalizeDepartmentIdsInput(mixed $raw): ?array
    {
        if (is_array($raw)) {
            return $raw;
        }

        if (is_int($raw)) {
            return [$raw];
        }

        if (! is_string($raw)) {
            return null;
        }

        $trimmed = trim($raw);

        if ($trimmed === '') {
            return [];
        }

        if (str_starts_with($trimmed, '[') && str_ends_with($trimmed, ']')) {
            $decoded = json_decode($trimmed, true);

            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                return $decoded;
            }
        }

        if (preg_match('/^\d+(\s*,\s*\d+)*$/', $trimmed) === 1) {
            return array_map(
                static fn (string $part): int => (int) trim($part),
                explode(',', $trimmed)
            );
        }

        return null;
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
            'image' => ['sometimes', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'remove_image' => ['sometimes', 'boolean'],
            'department_ids' => ['sometimes', 'nullable', 'array'],
            'department_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('departments', 'id')->where('is_active', true),
            ],
            'department_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('departments', 'id')->where('is_active', true),
            ],
            'role_ids' => ['sometimes', 'nullable', 'array'],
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
            'name.string' => 'إسم المستخدم يجب أن يكون نصا.',
            'name.max' => 'إسم المستخدم يجب ألا يتجاوز 255 حرفا.',

            'phone.string' => 'رقم الهاتف يجب أن يكون نصا.',
            'phone.max' => 'رقم الهاتف يجب ألا يتجاوز 20 خانة.',
            'phone.unique' => 'رقم الهاتف مسجل بالفعل.',

            'user_name.string' => 'اسم المستخدم يجب أن يكون نصا.',
            'user_name.min' => 'اسم المستخدم يجب ألا يقل عن 3 أحرف.',
            'user_name.max' => 'اسم المستخدم يجب ألا يتجاوز 100 حرف.',
            'user_name.unique' => 'اسم المستخدم مسجل بالفعل.',

            'email.email' => 'صيغة البريد الإلكتروني غير صحيحة.',
            'email.max' => 'البريد الإلكتروني يجب ألا يتجاوز 255 حرفا.',
            'email.unique' => 'البريد الإلكتروني مسجل بالفعل.',

            'image.image' => 'الملف المرفوع يجب أن يكون صورة صالحة.',
            'image.mimes' => 'صيغة الصورة غير مدعومة. الصيغ المسموحة هي: jpg، jpeg، png، webp.',
            'image.max' => 'حجم الصورة يجب ألا يتجاوز 5 ميجابايت.',
            'remove_image.boolean' => 'خيار حذف الصورة يجب أن يكون قيمة منطقية.',

            'department_ids.array' => 'الأقسام المحددة يجب أن تكون على شكل مصفوفة.',
            'department_ids.*.integer' => 'معرف القسم يجب أن يكون رقما صحيحا.',
            'department_ids.*.distinct' => 'لا يمكن تكرار نفس القسم أكثر من مرة.',
            'department_ids.*.exists' => 'أحد الأقسام المحددة غير موجود أو غير نشط.',

            'department_id.integer' => 'معرف القسم يجب أن يكون رقما صحيحا.',
            'department_id.exists' => 'القسم المحدد غير موجود أو غير نشط.',

            'role_ids.array' => 'الأدوار المحددة يجب أن تكون على شكل مصفوفة.',
            'role_ids.*.integer' => 'معرف الدور يجب أن يكون رقما صحيحا.',
            'role_ids.*.distinct' => 'لا يمكن تكرار نفس الدور أكثر من مرة.',
            'role_ids.*.exists' => 'أحد الأدوار المحددة غير موجود.',
        ];
    }
}
