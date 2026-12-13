<?php

namespace App\Modules\Archive\Presentation\API\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MoveFilesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $all = ArchiveFileUploadValidation::normalizeIdsPayload(
            $this->all(),
            ['file_ids', 'ids', 'file_id'],
            'file_ids',
        );

        if (! array_key_exists('target_folder_id', $all)) {
            if (array_key_exists('folder_id', $all)) {
                $all['target_folder_id'] = $this->input('folder_id');
            } elseif (array_key_exists('target_parent_id', $all)) {
                $all['target_folder_id'] = $this->input('target_parent_id');
            }
        }

        $this->replace($all);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'file_ids' => ['bail', 'required', 'array', 'min:1', 'max:'.ArchiveFileUploadValidation::MAX_FILES_PER_REQUEST],
            'file_ids.*' => ['required', 'integer', 'distinct'],
            'target_folder_id' => [
                'nullable',
                'integer',
                Rule::exists('folders', 'id')->whereNull('deleted_at'),
            ],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $all = $this->all();

            if (
                ! array_key_exists('target_folder_id', $all)
                && ! array_key_exists('folder_id', $all)
                && ! array_key_exists('target_parent_id', $all)
            ) {
                $validator->errors()->add('target_folder_id', 'يرجى تحديد المجلد الهدف (target_folder_id) لنقل الملفات إليه.');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file_ids.required' => 'يرجى تحديد ملف واحد على الأقل لنقله.',
            'file_ids.array' => 'حقل معرفات الملفات file_ids غير صالح.',
            'file_ids.min' => 'يرجى تحديد ملف واحد على الأقل لنقله.',
            'file_ids.max' => 'لا يمكن نقل أكثر من 20 ملفا في الطلب الواحد.',
            'file_ids.*.required' => 'معرف الملف غير صالح.',
            'file_ids.*.integer' => 'معرف كل ملف يجب أن يكون رقما صحيحا.',
            'file_ids.*.distinct' => 'لا يمكن تكرار نفس الملف في طلب النقل.',
            'target_folder_id.integer' => 'معرف المجلد الهدف يجب أن يكون رقما صحيحا أو فارغا للنقل إلى الجذر.',
            'target_folder_id.exists' => 'المجلد الهدف المحدد غير موجود.',
        ];
    }
}
