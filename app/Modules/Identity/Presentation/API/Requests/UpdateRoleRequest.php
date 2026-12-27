<?php

namespace App\Modules\Identity\Presentation\API\Requests;

use App\Modules\Identity\Domain\Enums\SystemPermission;
use App\Modules\Identity\Domain\Enums\SystemRole;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        if ($this->has('name') && is_string($this->input('name'))) {
            $normalized['name'] = trim($this->input('name'));
        }

        if ($this->has('label') && is_string($this->input('label'))) {
            $trimmedLabel = trim($this->input('label'));
            $normalized['label'] = $trimmedLabel !== '' ? $trimmedLabel : null;
        }

        if ($this->has('description') && is_string($this->input('description'))) {
            $trimmedDesc = trim($this->input('description'));
            $normalized['description'] = $trimmedDesc !== '' ? $trimmedDesc : null;
        }

        if ($this->has('permissions')) {
            $normalized['permissions'] = SystemPermission::normalizePermissionInput($this->input('permissions'));
        }

        if ($this->has('add_permissions')) {
            $normalized['add_permissions'] = SystemPermission::normalizePermissionInput($this->input('add_permissions'));
        }

        if ($this->has('remove_permissions')) {
            $normalized['remove_permissions'] = SystemPermission::normalizePermissionInput($this->input('remove_permissions'));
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
        $roleId = $this->route('role');

        return [
            'name' => [
                'sometimes',
                'required',
                'string',
                'min:2',
                'max:100',
                Rule::unique('roles', 'name')
                    ->where('guard_name', SystemPermission::GUARD)
                    ->ignore($roleId),
                static function (string $attribute, mixed $value, Closure $fail): void {
                    if (is_string($value) && mb_strtolower(trim($value)) === SystemRole::SUPER_ADMIN->value) {
                        $fail('لا يمكن استخدام الاسم المحجوز super_admin.');
                    }
                },
            ],
            'label' => ['sometimes', 'nullable', 'string', 'max:150'],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'permissions' => ['sometimes', 'array', 'min:1'],
            'permissions.*' => [
                'required',
                'string',
                'distinct',
                Rule::exists('permissions', 'name')->where('guard_name', SystemPermission::GUARD),
            ],
            'add_permissions' => ['sometimes', 'array', 'min:1'],
            'add_permissions.*' => [
                'required',
                'string',
                'distinct',
                Rule::exists('permissions', 'name')->where('guard_name', SystemPermission::GUARD),
            ],
            'remove_permissions' => ['sometimes', 'array', 'min:1'],
            'remove_permissions.*' => [
                'required',
                'string',
                'distinct',
                Rule::exists('permissions', 'name')->where('guard_name', SystemPermission::GUARD),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'اسم الدور مطلوب.',
            'name.string' => 'اسم الدور يجب أن يكون نصا.',
            'name.min' => 'اسم الدور يجب ألا يقل عن حرفين.',
            'name.max' => 'اسم الدور يجب ألا يتجاوز 100 حرف.',
            'name.unique' => 'اسم الدور موجود بالفعل.',

            'label.string' => 'الاسم المعروض للدور يجب أن يكون نصا.',
            'label.max' => 'الاسم المعروض للدور يجب ألا يتجاوز 150 حرفا.',

            'description.string' => 'وصف الدور يجب أن يكون نصا.',
            'description.max' => 'وصف الدور يجب ألا يتجاوز 500 حرف.',

            'permissions.array' => 'الصلاحيات يجب أن تكون على شكل مصفوفة.',
            'permissions.min' => 'يجب اختيار صلاحية واحدة على الأقل للدور.',
            'permissions.*.string' => 'اسم الصلاحية يجب أن يكون نصا.',
            'permissions.*.distinct' => 'لا يمكن تكرار نفس الصلاحية أكثر من مرة.',
            'permissions.*.exists' => 'إحدى الصلاحيات المحددة غير موجودة ضمن صلاحيات النظام.',

            'add_permissions.array' => 'الصلاحيات المراد إضافتها يجب أن تكون على شكل مصفوفة.',
            'add_permissions.min' => 'يجب تحديد صلاحية واحدة على الأقل للإضافة.',
            'add_permissions.*.exists' => 'إحدى الصلاحيات المراد إضافتها غير موجودة ضمن صلاحيات النظام.',

            'remove_permissions.array' => 'الصلاحيات المراد إزالتها يجب أن تكون على شكل مصفوفة.',
            'remove_permissions.min' => 'يجب تحديد صلاحية واحدة على الأقل للإزالة.',
            'remove_permissions.*.exists' => 'إحدى الصلاحيات المراد إزالتها غير موجودة ضمن صلاحيات النظام.',
        ];
    }
}
