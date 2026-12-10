<?php

namespace App\Modules\RecycleBin\Presentation\API\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ListRecycleBinRequest extends FormRequest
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
            'type' => ['nullable', 'string', 'in:all,folders,files'],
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
            'type.in' => 'نوع العناصر المطلوبة يجب أن يكون all أو folders أو files.',
            'department_id.integer' => 'معرف القسم يجب أن يكون رقما صحيحا.',
            'department_id.exists' => 'القسم المحدد غير موجود.',
            'search.max' => 'نص البحث يجب ألا يتجاوز 255 حرفا.',
            'per_page.integer' => 'عدد العناصر في الصفحة يجب أن يكون رقما صحيحا.',
            'per_page.min' => 'الحد الأدنى لعدد العناصر في الصفحة هو 1.',
            'per_page.max' => 'الحد الأقصى لعدد العناصر في الصفحة هو 100.',
        ];
    }
}
