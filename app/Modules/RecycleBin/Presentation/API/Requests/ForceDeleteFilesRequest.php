<?php

namespace App\Modules\RecycleBin\Presentation\API\Requests;

use App\Modules\Archive\Presentation\API\Requests\ArchiveFileUploadValidation;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ForceDeleteFilesRequest extends FormRequest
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
            ['file_ids', 'ids', 'file_id'],
            'file_ids',
        );
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'file_ids' => ['bail', 'required', 'array', 'min:1', 'max:'.ArchiveFileUploadValidation::MAX_BATCH_IDS_PER_REQUEST],
            'file_ids.*' => ['required', 'integer', 'distinct'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file_ids.required' => 'يرجى تحديد ملف واحد على الأقل لحذفه نهائياً.',
            'file_ids.array' => 'حقل معرفات الملفات file_ids غير صالح.',
            'file_ids.min' => 'يرجى تحديد ملف واحد على الأقل لحذفه نهائياً.',
            'file_ids.max' => 'لا يمكن الحذف النهائي لأكثر من 50 ملفا في الطلب الواحد.',
            'file_ids.*.required' => 'معرف الملف غير صالح.',
            'file_ids.*.integer' => 'معرف كل ملف يجب أن يكون رقما صحيحا.',
            'file_ids.*.distinct' => 'لا يمكن تكرار نفس الملف في طلب الحذف النهائي.',
        ];
    }
}
