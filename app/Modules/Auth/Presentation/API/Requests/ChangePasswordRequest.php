<?php

namespace App\Modules\Auth\Presentation\API\Requests;

use App\Shared\Rules\TrustedEmailRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ChangePasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('email') && is_string($this->input('email'))) {
            $trimmed = strtolower(trim($this->input('email')));

            $this->merge([
                'email' => $trimmed !== '' ? $trimmed : null,
            ]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $user = $this->user();
        $emailRequired = $user === null || $user->email === null;

        return [
            'current_password' => ['required', 'string'],
            'new_password' => ['required', 'string', 'min:8', 'confirmed'],
            'email' => [
                $emailRequired ? 'required' : 'sometimes',
                'string',
                'max:255',
                'email:rfc,spoof',
                new TrustedEmailRule,
                Rule::unique('users', 'email')->ignore($user?->id),
            ],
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

            'email.required' => 'البريد الإلكتروني مطلوب لإكمال إعداد الحساب.',
            'email.string' => 'البريد الإلكتروني يجب أن يكون نصا.',
            'email.max' => 'البريد الإلكتروني يجب ألا يتجاوز 255 حرفا.',
            'email.email' => 'صيغة البريد الإلكتروني غير صحيحة أو مشبوهة.',
            'email.unique' => 'البريد الإلكتروني مسجل لحساب آخر بالفعل.',

            'device_name.string' => 'اسم الجهاز يجب أن يكون نصا.',
            'device_name.max' => 'اسم الجهاز يجب ألا يتجاوز 100 حرف.',
        ];
    }
}
