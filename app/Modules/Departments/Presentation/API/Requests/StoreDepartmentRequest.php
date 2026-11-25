<?php

namespace App\Modules\Departments\Presentation\API\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreDepartmentRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255', 'unique:departments,name'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'إسم القسم مطلوب.',
            'name.string' => 'إسم القسم يجب أن يكون نصا.',
            'name.max' => 'إسم القسم يجب ألا يتجاوز 255 حرفا.',
            'name.unique' => 'القسم موجود بالفعل.',

            'description.string' => 'وصف القسم يجب أن يكون نصا.',
            'description.max' => 'وصف القسم يجب ألا يتجاوز 1000 حرف.',

            'is_active.boolean' => 'حالة القسم يجب أن تكون نشط أو غير نشط.',
        ];
    }
}
