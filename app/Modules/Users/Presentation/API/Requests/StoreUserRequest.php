<?php

namespace App\Modules\Users\Presentation\API\Requests;

use App\Modules\Identity\Domain\Enums\SystemPermission;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class StoreUserRequest extends BaseUserRequest
{
    protected function prepareForValidation(): void
    {
        ['normalized' => $normalized] = $this->normalizeCommonUserInputs();

        if ($this->has('image') && ! $this->hasFile('image') && is_string($this->input('image')) && trim($this->input('image')) === '') {
            $normalized['image'] = null;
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
            ...$this->sharedUserRules(),
            'name' => ['required', 'string', 'max:255'],
            'phone' => [
                'required',
                'string',
                'max:20',
                'unique:users,phone',
            ],
            'user_name' => [
                'sometimes',
                'nullable',
                'string',
                'min:3',
                'max:100',
                'unique:users,user_name',
            ],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'role_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('roles', 'id')
                    ->where('guard_name', SystemPermission::GUARD)
                    ->where('is_template', true),
            ],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...$this->sharedUserMessages(),
            'name.required' => 'إسم المستخدم مطلوب.',
            'phone.required' => 'رقم الهاتف مطلوب.',
            'email.required' => 'البريد الإلكتروني مطلوب.',
            'is_active.boolean' => 'حالة المستخدم يجب أن تكون نشط أو غير نشط.',
        ];
    }
}
