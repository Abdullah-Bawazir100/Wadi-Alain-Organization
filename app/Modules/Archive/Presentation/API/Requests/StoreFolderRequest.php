<?php

namespace App\Modules\Archive\Presentation\API\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFolderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('name') && is_string($this->input('name'))) {
            $this->merge([
                'name' => trim($this->input('name')),
            ]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:1', 'max:150', 'not_regex:/[\/\\\\]|\.\./'],
            'department_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('departments', 'id')->where('is_active', true),
            ],
            'parent_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('folders', 'id')->whereNull('deleted_at'),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'اسم المجلد مطلوب.',
            'name.string' => 'اسم المجلد يجب أن يكون نصا.',
            'name.max' => 'اسم المجلد يجب ألا يتجاوز 150 حرفا.',
            'name.not_regex' => 'اسم المجلد يحتوي على رموز مسار غير مسموحة.',

            'department_id.integer' => 'معرف القسم يجب أن يكون رقما صحيحا.',
            'department_id.exists' => 'القسم المحدد غير موجود أو غير نشط.',

            'parent_id.integer' => 'معرف المجلد الأب يجب أن يكون رقما صحيحا.',
            'parent_id.exists' => 'المجلد الأب المحدد غير موجود.',
        ];
    }
}
