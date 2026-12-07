<?php

namespace App\Modules\Auth\Presentation\API\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class VerifyPasswordResetOtpRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        if ($this->has('email') && is_string($this->input('email'))) {
            $normalized['email'] = strtolower(trim($this->input('email')));
        }

        if ($this->has('code') && (is_string($this->input('code')) || is_numeric($this->input('code')))) {
            $normalized['code'] = trim((string) $this->input('code'));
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
            'email' => ['required', 'string', 'email', 'max:255', 'exists:users,email'],
            'code' => ['required', 'string', 'digits:6'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.required' => 'البريد الإلكتروني مطلوب.',
            'email.string' => 'البريد الإلكتروني يجب أن يكون نصا.',
            'email.email' => 'يرجى إدخال بريد إلكتروني صحيح.',
            'email.max' => 'البريد الإلكتروني يجب ألا يتجاوز 255 حرفا.',
            'email.exists' => 'البريد الإلكتروني غير مسجل في النظام.',
            'code.required' => 'رمز التحقق مطلوب.',
            'code.string' => 'رمز التحقق يجب أن يكون نصا رقميا.',
            'code.digits' => 'رمز التحقق يجب أن يتكون من 6 أرقام.',
        ];
    }
}
