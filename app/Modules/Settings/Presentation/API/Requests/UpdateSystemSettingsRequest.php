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
            'share_default_duration_hours' => ['sometimes', 'integer', 'min:1', 'max:8760'],
            'share_allowed_durations_hours' => ['sometimes', 'array', 'min:1', 'max:10'],
            'share_allowed_durations_hours.*' => ['required', 'integer', 'min:1', 'max:8760', 'distinct'],
            'share_download_url_ttl_minutes' => ['sometimes', 'integer', 'min:1', 'max:60'],
            'share_allow_password_protection' => ['sometimes', 'boolean'],
            'share_allow_download' => ['sometimes', 'boolean'],
            'share_allow_never_expires' => ['sometimes', 'boolean'],
            'organization_name' => ['sometimes', 'required', 'string', 'min:2', 'max:150'],
            'organization_logo_url' => ['sometimes', 'nullable', 'string', 'max:500'],
            'share_portal_title' => ['sometimes', 'required', 'string', 'min:2', 'max:150'],
            'backup_schedule_time' => ['sometimes', 'required', 'string', 'date_format:H:i'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $keys = [
                'password_min_length',
                'login_max_attempts',
                'login_lockout_minutes',
                'share_default_duration_hours',
                'share_allowed_durations_hours',
                'share_download_url_ttl_minutes',
                'share_allow_password_protection',
                'share_allow_download',
                'share_allow_never_expires',
                'organization_name',
                'organization_logo_url',
                'share_portal_title',
                'backup_schedule_time',
            ];

            $hasAny = false;

            foreach ($keys as $key) {
                if ($this->has($key)) {
                    $hasAny = true;
                    break;
                }
            }

            if (! $hasAny) {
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

            'share_default_duration_hours.integer' => 'مدة المشاركة الافتراضية يجب أن تكون رقما صحيحا بالساعات.',
            'share_default_duration_hours.min' => 'مدة المشاركة الافتراضية يجب ألا تقل عن ساعة واحدة.',
            'share_default_duration_hours.max' => 'مدة المشاركة الافتراضية يجب ألا تتجاوز 8760 ساعة.',

            'share_allowed_durations_hours.array' => 'مدد المشاركة المسموح بها يجب أن تكون مصفوفة.',
            'share_allowed_durations_hours.min' => 'يرجى تحديد مدة واحدة على الأقل ضمن المدد المسموح بها.',
            'share_allowed_durations_hours.*.integer' => 'كل مدة مشاركة مسموح بها يجب أن تكون رقما صحيحا بالساعات.',
            'share_allowed_durations_hours.*.min' => 'كل مدة مشاركة مسموح بها يجب ألا تقل عن ساعة واحدة.',
            'share_allowed_durations_hours.*.distinct' => 'لا يمكن تكرار نفس المدة ضمن المدد المسموح بها.',

            'share_download_url_ttl_minutes.integer' => 'مدة صلاحية رابط التنزيل المؤقت يجب أن تكون رقما صحيحا بالدقائق.',
            'share_download_url_ttl_minutes.min' => 'مدة صلاحية رابط التنزيل المؤقت يجب ألا تقل عن دقيقة واحدة.',
            'share_download_url_ttl_minutes.max' => 'مدة صلاحية رابط التنزيل المؤقت يجب ألا تتجاوز 60 دقيقة.',

            'share_allow_password_protection.boolean' => 'خيار تفعيل كلمة مرور المشاركة يجب أن يكون قيمة منطقية.',
            'share_allow_download.boolean' => 'خيار السماح بالتنزيل يجب أن يكون قيمة منطقية.',
            'share_allow_never_expires.boolean' => 'خيار السماح بالروابط مفتوحة المدة يجب أن يكون قيمة منطقية.',

            'organization_name.min' => 'اسم المؤسسة يجب ألا يقل عن حرفين.',
            'organization_name.max' => 'اسم المؤسسة يجب ألا يتجاوز 150 حرفا.',
            'organization_logo_url.max' => 'رابط شعار المؤسسة يجب ألا يتجاوز 500 حرف.',
            'share_portal_title.min' => 'عنوان بوابة المشاركة يجب ألا يقل عن حرفين.',
            'share_portal_title.max' => 'عنوان بوابة المشاركة يجب ألا يتجاوز 150 حرفا.',

            'backup_schedule_time.required' => 'توقيت النسخ الاحتياطي التلقائي مطلوب.',
            'backup_schedule_time.string' => 'توقيت النسخ الاحتياطي التلقائي يجب أن يكون نصا.',
            'backup_schedule_time.date_format' => 'توقيت النسخ الاحتياطي التلقائي يجب أن يكون بصيغة 24 ساعة مثل 02:00.',
        ];
    }
}
