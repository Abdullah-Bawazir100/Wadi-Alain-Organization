<?php

namespace App\Modules\Users\Presentation\API\Requests;

use App\Modules\Identity\Domain\Enums\SystemPermission;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateUserDepartmentStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        $activeRaw = $this->input('active');
        $parsedActive = is_bool($activeRaw)
            ? $activeRaw
            : filter_var($activeRaw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        if ($parsedActive === true) {
            return $user->can(SystemPermission::USERS_ACTIVATE->value);
        }

        if ($parsedActive === false) {
            return $user->can(SystemPermission::USERS_DEACTIVATE->value);
        }

        return $user->can(SystemPermission::USERS_ACTIVATE->value)
            || $user->can(SystemPermission::USERS_DEACTIVATE->value);
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('active') && is_string($this->input('active'))) {
            $parsed = filter_var($this->input('active'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

            if ($parsed !== null) {
                $this->merge(['active' => $parsed]);
            }
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'department_id' => ['required', 'integer', 'exists:departments,id'],
            'active' => ['required', 'boolean'],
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

            'department_id.required' => 'معرف القسم مطلوب.',
            'department_id.integer' => 'معرف القسم يجب أن يكون رقما صحيحا.',
            'department_id.exists' => 'القسم المحدد غير موجود.',

            'active.required' => 'حالة نشاط المستخدم داخل القسم مطلوبة.',
            'active.boolean' => 'حالة نشاط المستخدم يجب أن تكون true أو false.',
        ];
    }
}
