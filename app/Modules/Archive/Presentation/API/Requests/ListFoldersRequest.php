<?php

namespace App\Modules\Archive\Presentation\API\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ListFoldersRequest extends FormRequest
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
            'parent_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'department_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'search' => ['sometimes', 'nullable', 'string', 'max:150'],
            'all_levels' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'parent_id.integer' => 'معرف المجلد الأب يجب أن يكون رقما صحيحا.',
            'parent_id.min' => 'معرف المجلد الأب غير صالح.',
            'department_id.integer' => 'معرف القسم يجب أن يكون رقما صحيحا.',
            'department_id.min' => 'معرف القسم غير صالح.',
            'search.max' => 'نص البحث يجب ألا يتجاوز 150 حرفا.',
            'all_levels.boolean' => 'خيار عرض جميع المستويات يجب أن يكون قيمة منطقية.',
            'per_page.integer' => 'عدد العناصر في الصفحة يجب أن يكون رقما صحيحا.',
            'per_page.min' => 'عدد العناصر في الصفحة يجب ألا يقل عن 1.',
            'per_page.max' => 'عدد العناصر في الصفحة يجب ألا يتجاوز 100.',
        ];
    }
}
