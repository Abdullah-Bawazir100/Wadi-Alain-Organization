<?php

namespace App\Modules\Archive\Presentation\API\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class SoftDeleteFoldersRequest extends FormRequest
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
            'confirm' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'folder_ids.required' => 'يرجى تحديد مجلد واحد على الأقل لحذفه.',
            'folder_ids.array' => 'حقل معرفات المجلدات folder_ids غير صالح.',
            'folder_ids.min' => 'يرجى تحديد مجلد واحد على الأقل لحذفه.',
            'folder_ids.max' => 'لا يمكن حذف أكثر من 50 مجلداً في الطلب الواحد.',
            'folder_ids.*.required' => 'معرف المجلد غير صالح.',
            'folder_ids.*.integer' => 'معرف كل مجلد يجب أن يكون رقما صحيحا.',
            'folder_ids.*.distinct' => 'لا يمكن تكرار نفس المجلد في طلب الحذف.',
            'confirm.boolean' => 'حقل تأكيد الحذف confirm يجب أن يكون قيمة منطقية.',
        ];
    }
}
