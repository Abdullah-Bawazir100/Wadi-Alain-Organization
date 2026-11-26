<?php

namespace App\Modules\Departments\Presentation\API\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ActivateDepartmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (['activate_users', 'with_users'] as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $parsed = filter_var($this->input($field), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

                if ($parsed !== null) {
                    $this->merge([$field => $parsed]);
                }
            }
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'activate_users' => ['sometimes', 'boolean'],
            'with_users' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'activate_users.boolean' => 'خيار تفعيل الموظفين يجب أن يكون قيمة منطقية.',
            'with_users.boolean' => 'خيار تفعيل الموظفين يجب أن يكون قيمة منطقية.',
        ];
    }

    public function shouldActivateUsers(): bool
    {
        if ($this->has('activate_users')) {
            return $this->boolean('activate_users');
        }

        return $this->boolean('with_users');
    }
}
