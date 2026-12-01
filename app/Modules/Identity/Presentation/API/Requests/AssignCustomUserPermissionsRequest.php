<?php

namespace App\Modules\Identity\Presentation\API\Requests;

use App\Modules\Identity\Domain\Enums\SystemPermission;
use App\Modules\Identity\Domain\Enums\SystemRole;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AssignCustomUserPermissionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        if ($this->has('role') && is_string($this->input('role'))) {
            $normalized['role'] = trim($this->input('role'));
        }

        if ($this->has('permissions') && is_string($this->input('permissions'))) {
            $trimmed = trim($this->input('permissions'));

            if (str_starts_with($trimmed, '[') && str_ends_with($trimmed, ']')) {
                $decoded = json_decode($trimmed, true);

                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                    $normalized['permissions'] = $decoded;
                }
            } elseif ($trimmed !== '') {
                $normalized['permissions'] = array_values(array_filter(
                    array_map('trim', explode(',', $trimmed)),
                    static fn (string $item): bool => $item !== ''
                ));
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
        return [
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'role' => [
                'required',
                'string',
                'min:2',
                'max:150',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (is_string($value) && mb_strtolower(trim($value)) === SystemRole::SUPER_ADMIN->value) {
                        $fail('لا يمكن استخدام المسمى المحجوز super_admin كدور مخصص.');
                    }
                },
            ],
            'permissions' => ['required', 'array', 'min:1'],
            'permissions.*' => [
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
            'user_id.required' => 'معرف المستخدم مطلوب.',
            'user_id.integer' => 'معرف المستخدم يجب أن يكون رقما صحيحا.',
            'user_id.exists' => 'المستخدم المحدد غير موجود.',

            'role.required' => 'المسمى الوظيفي (الدور) مطلوب.',
            'role.string' => 'المسمى الوظيفي يجب أن يكون نصا.',
            'role.min' => 'المسمى الوظيفي يجب ألا يقل عن حرفين.',
            'role.max' => 'المسمى الوظيفي يجب ألا يتجاوز 150 حرفا.',

            'permissions.required' => 'يجب اختيار صلاحية واحدة على الأقل للمستخدم.',
            'permissions.array' => 'الصلاحيات يجب أن تكون على شكل مصفوفة.',
            'permissions.min' => 'يجب اختيار صلاحية واحدة على الأقل للمستخدم.',
            'permissions.*.string' => 'اسم الصلاحية يجب أن يكون نصا.',
            'permissions.*.distinct' => 'لا يمكن تكرار نفس الصلاحية أكثر من مرة.',
            'permissions.*.exists' => 'إحدى الصلاحيات المحددة غير موجودة ضمن صلاحيات النظام.',
        ];
    }
}
