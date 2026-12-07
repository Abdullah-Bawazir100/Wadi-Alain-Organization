<?php

namespace App\Modules\Settings\Presentation\API\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSystemSettingsRequest extends FormRequest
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
            'password_min_length' => ['sometimes', 'integer', 'min:6', 'max:32'],
            'login_max_attempts' => ['sometimes', 'integer', 'min:1', 'max:20'],
            'login_lockout_minutes' => ['sometimes', 'integer', 'min:1', 'max:1440'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (
                ! $this->has('password_min_length')
                && ! $this->has('login_max_attempts')
                && ! $this->has('login_lockout_minutes')
            ) {
                $validator->errors()->add('settings', 'يرجى إرسال إعداد واحد على الأقل للتحديث.');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'password_min_length.integer' => 'الحد الأدنى لطول كلمة المرور يجب أن يكون رقما صحيحا.',
            'password_min_length.min' => 'الحد الأدنى لطول كلمة المرور يجب ألا يقل عن 6 أحرف.',
            'password_min_length.max' => 'الحد الأدنى لطول كلمة المرور يجب ألا يتجاوز 32 حرفا.',

            'login_max_attempts.integer' => 'عدد المحاولات الفاشلة لتسجيل الدخول يجب أن يكون رقما صحيحا.',
            'login_max_attempts.min' => 'عدد المحاولات الفاشلة لتسجيل الدخول يجب ألا يقل عن محاولة واحدة.',
            'login_max_attempts.max' => 'عدد المحاولات الفاشلة لتسجيل الدخول يجب ألا يتجاوز 20 محاولة.',

            'login_lockout_minutes.integer' => 'مدة إقفال تسجيل الدخول يجب أن تكون رقما صحيحا بالدقائق.',
            'login_lockout_minutes.min' => 'مدة إقفال تسجيل الدخول يجب ألا تقل عن دقيقة واحدة.',
            'login_lockout_minutes.max' => 'مدة إقفال تسجيل الدخول يجب ألا تتجاوز 1440 دقيقة (24 ساعة).',
        ];
    }
}
