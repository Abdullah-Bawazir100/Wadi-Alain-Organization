<?php

namespace App\Modules\Archive\Presentation\API\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateFolderRequest extends FormRequest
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
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'اسم المجلد الجديد مطلوب.',
            'name.string' => 'اسم المجلد يجب أن يكون نصا.',
            'name.min' => 'اسم المجلد لا يمكن أن يكون فارغا.',
            'name.max' => 'اسم المجلد يجب ألا يتجاوز 150 حرفا.',
            'name.not_regex' => 'اسم المجلد يحتوي على رموز مسار غير مسموحة.',
        ];
    }
}
