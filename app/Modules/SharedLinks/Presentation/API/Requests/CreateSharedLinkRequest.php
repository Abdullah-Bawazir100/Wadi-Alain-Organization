<?php

namespace App\Modules\SharedLinks\Presentation\API\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class CreateSharedLinkRequest extends FormRequest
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
            'resource_type' => ['required', 'string', 'in:folder,file'],
            'resource_id' => ['required', 'integer', 'min:1'],
            'duration_hours' => ['nullable', 'integer', 'min:1', 'max:8760'],
            'never_expires' => ['sometimes', 'boolean'],
            'allow_view' => ['nullable', 'boolean'],
            'allow_download' => ['nullable', 'boolean'],
            'password' => ['nullable', 'string', 'min:4', 'max:100'],
            'title' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $allowView = $this->has('allow_view') ? $this->boolean('allow_view') : true;
            $hasDownload = $this->has('allow_download');
            $allowDownload = $hasDownload ? $this->boolean('allow_download') : true;

            if (! $allowView && ! $allowDownload) {
                $validator->errors()->add('allow_view', 'يجب تفعيل خيار العرض أو التنزيل على الأقل.');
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
            'resource_type.required' => 'يرجى تحديد نوع المورد المراد مشاركته (folder أو file).',
            'resource_type.in' => 'نوع المورد يجب أن يكون folder أو file.',
            'resource_id.required' => 'يرجى تحديد معرف المجلد أو الملف المراد مشاركته.',
            'resource_id.integer' => 'معرف المورد يجب أن يكون رقما صحيحا.',
            'resource_id.min' => 'معرف المورد غير صالح.',
            'duration_hours.integer' => 'مدة المشاركة يجب أن تكون رقما صحيحا بالساعات.',
            'never_expires.boolean' => 'خيار المدة المفتوحة يجب أن يكون قيمة منطقية.',
            'allow_view.boolean' => 'حقل السماح بالعرض يجب أن يكون قيمة منطقية.',
            'allow_download.boolean' => 'حقل السماح بالتنزيل يجب أن يكون قيمة منطقية.',
            'password.min' => 'كلمة مرور رابط المشاركة يجب ألا تقل عن 4 أحرف.',
            'password.max' => 'كلمة مرور رابط المشاركة يجب ألا تتجاوز 100 حرف.',
            'title.max' => 'عنوان المشاركة يجب ألا يتجاوز 255 حرفا.',
        ];
    }
}
