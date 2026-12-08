<?php

namespace App\Modules\Archive\Presentation\API\Requests;

use App\Models\File;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListFilesRequest extends FormRequest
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
            'folder_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'department_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'status' => [
                'sometimes',
                'nullable',
                'string',
                Rule::in([
                    File::STATUS_PENDING,
                    File::STATUS_UPLOADING,
                    File::STATUS_UPLOADED,
                    File::STATUS_FAILED,
                ]),
            ],
            'extension' => ['sometimes', 'nullable', 'string', 'max:30'],
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'folder_id.integer' => 'معرف المجلد يجب أن يكون رقما صحيحا.',
            'folder_id.min' => 'معرف المجلد غير صالح.',
            'department_id.integer' => 'معرف القسم يجب أن يكون رقما صحيحا.',
            'department_id.min' => 'معرف القسم غير صالح.',
            'status.in' => 'حالة الملف المحددة غير صالحة.',
            'extension.max' => 'امتداد الملف يجب ألا يتجاوز 30 حرفا.',
            'search.max' => 'نص البحث يجب ألا يتجاوز 255 حرفا.',
            'per_page.integer' => 'عدد العناصر في الصفحة يجب أن يكون رقما صحيحا.',
            'per_page.min' => 'عدد العناصر في الصفحة يجب ألا يقل عن 1.',
            'per_page.max' => 'عدد العناصر في الصفحة يجب ألا يتجاوز 100.',
        ];
    }
}
