<?php

namespace App\Modules\RecycleBin\Presentation\API\Requests;

use App\Modules\Archive\Presentation\API\Requests\ArchiveFileUploadValidation;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class RestoreFoldersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function validationData(): array
    {
        return ArchiveFileUploadValidation::normalizeIdsPayload(
            parent::validationData(),
            ['folder_ids', 'ids', 'folder_id'],
            'folder_ids',
        );
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'folder_ids' => ['bail', 'required', 'array', 'min:1', 'max:'.ArchiveFileUploadValidation::MAX_BATCH_IDS_PER_REQUEST],
            'folder_ids.*' => ['required', 'integer', 'distinct'],
            'include_contents' => ['nullable', 'boolean'],
            'on_conflict' => ['nullable', 'string', 'in:fail,rename'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'folder_ids.required' => 'يرجى تحديد مجلد واحد على الأقل لاستعادته.',
            'folder_ids.array' => 'حقل معرفات المجلدات folder_ids غير صالح.',
            'folder_ids.min' => 'يرجى تحديد مجلد واحد على الأقل لاستعادته.',
            'folder_ids.max' => 'لا يمكن استعادة أكثر من 50 مجلداً في الطلب الواحد.',
            'folder_ids.*.required' => 'معرف المجلد غير صالح.',
            'folder_ids.*.integer' => 'معرف كل مجلد يجب أن يكون رقما صحيحا.',
            'folder_ids.*.distinct' => 'لا يمكن تكرار نفس المجلد في طلب الاستعادة.',
            'include_contents.boolean' => 'حقل استعادة المحتويات include_contents يجب أن يكون قيمة منطقية.',
            'on_conflict.in' => 'خيار التعارض on_conflict يجب أن يكون fail أو rename.',
        ];
    }
}
