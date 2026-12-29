<?php

namespace App\Modules\SharedLinks\Presentation\API\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSharedLinkRequest extends FormRequest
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
            'title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'duration_hours' => ['sometimes', 'integer', 'min:1', 'max:8760'],
            'never_expires' => ['sometimes', 'boolean'],
            'allow_view' => ['sometimes', 'boolean'],
            'allow_download' => ['sometimes', 'boolean'],
            'password' => ['sometimes', 'nullable', 'string', 'min:4', 'max:100'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $keys = ['title', 'duration_hours', 'never_expires', 'allow_view', 'allow_download', 'password'];
            $hasAny = false;

            foreach ($keys as $key) {
                if ($this->has($key)) {
                    $hasAny = true;
                    break;
                }
            }

            if (! $hasAny) {
                $validator->errors()->add('shared_link', 'يرجى إرسال حقل واحد على الأقل للتحديث.');
            }

            if ($this->boolean('never_expires') && $this->filled('duration_hours')) {
                $validator->errors()->add('duration_hours', 'لا يمكن تحديد مدة بالساعات عند تفعيل خيار المدة المفتوحة.');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.max' => 'عنوان المشاركة يجب ألا يتجاوز 255 حرفا.',
            'duration_hours.integer' => 'مدة المشاركة يجب أن تكون رقما صحيحا بالساعات.',
            'never_expires.boolean' => 'خيار المدة المفتوحة يجب أن يكون قيمة منطقية.',
            'allow_view.boolean' => 'حقل السماح بالعرض يجب أن يكون قيمة منطقية.',
            'allow_download.boolean' => 'حقل السماح بالتنزيل يجب أن يكون قيمة منطقية.',
            'password.min' => 'كلمة مرور رابط المشاركة يجب ألا تقل عن 4 أحرف.',
            'password.max' => 'كلمة مرور رابط المشاركة يجب ألا يتجاوز 100 حرف.',
        ];
    }
}
