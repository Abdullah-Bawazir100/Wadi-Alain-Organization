<?php

namespace App\Modules\Auth\Presentation\API\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('user_name') && is_string($this->input('user_name'))) {
            $this->merge([
                'user_name' => trim($this->input('user_name')),
            ]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'user_name' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
            'device_name' => ['sometimes', 'nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'user_name.required' => 'اسم المستخدم أو البريد الإلكتروني مطلوب.',
            'user_name.string' => 'اسم المستخدم يجب أن يكون نصا.',
            'user_name.max' => 'اسم المستخدم يجب ألا يتجاوز 255 حرفا.',

            'password.required' => 'كلمة المرور مطلوبة.',
            'password.string' => 'كلمة المرور يجب أن تكون نصا.',

            'device_name.string' => 'اسم الجهاز يجب أن يكون نصا.',
            'device_name.max' => 'اسم الجهاز يجب ألا يتجاوز 100 حرف.',
        ];
    }
}
