<?php

namespace App\Modules\Archive\Presentation\API\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateFileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (! $this->has('original_name') && $this->has('name') && is_string($this->input('name'))) {
            $this->merge([
                'original_name' => trim($this->input('name')),
            ]);
        } elseif ($this->has('original_name') && is_string($this->input('original_name'))) {
            $this->merge([
                'original_name' => trim($this->input('original_name')),
            ]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'original_name' => [
                'required',
                'string',
                'min:1',
                'max:255',
                'not_regex:/[\/\\\\]|\.\./',
                ArchiveFileUploadValidation::safeFileNameRule(),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'original_name.required' => 'اسم الملف الجديد مطلوب.',
            'original_name.string' => 'اسم الملف يجب أن يكون نصا.',
            'original_name.min' => 'اسم الملف لا يمكن أن يكون فارغا.',
            'original_name.max' => 'اسم الملف يجب ألا يتجاوز 255 حرفا.',
            'original_name.not_regex' => 'اسم الملف يحتوي على رموز مسار غير مسموحة.',
        ];
    }
}
