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
        $all = $this->all();

        if (! array_key_exists('target_folder_id', $all)) {
            if (array_key_exists('folder_id', $all)) {
                $this->merge(['target_folder_id' => $this->input('folder_id')]);
            } elseif (array_key_exists('target_parent_id', $all)) {
                $this->merge(['target_folder_id' => $this->input('target_parent_id')]);
            }
        }

        $rawIds = $this->input('file_ids', $this->input('ids', $this->input('file_id')));

        if (is_string($rawIds)) {
            $trimmed = trim($rawIds);

            if (str_starts_with($trimmed, '[')) {
                $decoded = json_decode($trimmed, true);
                $rawIds = json_last_error() === JSON_ERROR_NONE && is_array($decoded) ? $decoded : $rawIds;
            } elseif ($trimmed !== '') {
                $rawIds = array_values(array_filter(array_map('trim', explode(',', $trimmed)), static fn (string $v): bool => $v !== ''));
            }
        } elseif (is_int($rawIds)) {
            $rawIds = [$rawIds];
        }

        if ($rawIds !== null) {
            $this->merge(['file_ids' => $rawIds]);
        }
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
