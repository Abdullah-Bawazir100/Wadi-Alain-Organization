<?php

namespace App\Modules\Users\Presentation\API\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class IndexUserAttachmentRequest extends FormRequest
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
            'user_id' => ['sometimes', 'integer', 'min:1'],
            'search' => ['sometimes', 'nullable', 'string', 'max:150'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'user_id.integer' => 'معرف المستخدم يجب أن يكون رقما صحيحا.',
            'user_id.min' => 'معرف المستخدم غير صالح.',
            'search.string' => 'نص البحث يجب أن يكون نصا صحيحا.',
            'search.max' => 'نص البحث يجب ألا يتجاوز 150 حرفا.',
            'per_page.integer' => 'عدد العناصر في الصفحة يجب أن يكون رقما صحيحا.',
            'per_page.min' => 'عدد العناصر في الصفحة يجب أن يكون 1 على الأقل.',
            'per_page.max' => 'عدد العناصر في الصفحة يجب ألا يتجاوز 100.',
        ];
    }
}
