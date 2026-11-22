<?php

namespace App\Modules\Auth\Presentation\API\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ChangePasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string'],
            'new_password' => ['required', 'string', 'min:8', 'confirmed'],
            'device_name' => ['sometimes', 'nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'current_password.required' => 'كلمة المرور الحالية مطلوبة.',
            'current_password.string' => 'كلمة المرور الحالية يجب أن تكون نصا.',

            'new_password.required' => 'كلمة المرور الجديدة مطلوبة.',
            'new_password.string' => 'كلمة المرور الجديدة يجب أن تكون نصا.',
            'new_password.min' => 'كلمة المرور الجديدة يجب ألا تقل عن 8 أحرف.',
            'new_password.confirmed' => 'تأكيد كلمة المرور الجديدة غير متطابق.',

            'device_name.string' => 'اسم الجهاز يجب أن يكون نصا.',
            'device_name.max' => 'اسم الجهاز يجب ألا يتجاوز 100 حرف.',
        ];
    }
}
