<?php

namespace App\Modules\SharedLinks\Presentation\API\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ListSharedLinksRequest extends FormRequest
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
            'resource_type' => ['nullable', 'string', 'in:folder,file'],
            'status' => ['nullable', 'string', 'in:active,expired,revoked'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'search' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'resource_type.in' => 'نوع المورد يجب أن يكون folder أو file.',
            'status.in' => 'حالة الرابط يجب أن تكون active أو expired أو revoked.',
            'department_id.integer' => 'معرف القسم يجب أن يكون رقما صحيحا.',
            'department_id.exists' => 'القسم المحدد غير موجود.',
            'search.max' => 'نص البحث يجب ألا يتجاوز 255 حرفا.',
            'per_page.integer' => 'عدد العناصر في الصفحة يجب أن يكون رقما صحيحا.',
            'per_page.min' => 'الحد الأدنى لعدد العناصر في الصفحة هو 1.',
            'per_page.max' => 'الحد الأقصى لعدد العناصر في الصفحة هو 100.',
        ];
    }
}
