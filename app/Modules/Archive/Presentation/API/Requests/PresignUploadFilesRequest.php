<?php

namespace App\Modules\Archive\Presentation\API\Requests;

use App\Modules\Archive\Application\DTOs\PresignArchiveFileItemDTO;
use App\Modules\Archive\Application\DTOs\PresignArchiveUploadsDTO;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PresignUploadFilesRequest extends FormRequest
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
        return ArchiveFileUploadValidation::normalizeFilesPayload(
            parent::validationData(),
            ['original_name', 'mime_type', 'size'],
        );
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'folder_id' => [
                'required',
                'integer',
                Rule::exists('folders', 'id')->whereNull('deleted_at'),
            ],
            'files' => ['bail', 'required', 'array', 'min:1', 'max:'.ArchiveFileUploadValidation::MAX_FILES_PER_REQUEST],
            'files.*' => ['required', 'array'],
            'files.*.original_name' => [
                'required',
                'string',
                'min:1',
                'max:255',
                'not_regex:/[\/\\\\]|\.\./',
                ArchiveFileUploadValidation::safeFileNameRule(),
            ],
            'files.*.mime_type' => ['sometimes', 'nullable', 'string', 'max:150'],
            'files.*.size' => [
                'sometimes',
                'nullable',
                'integer',
                'min:1',
                'max:'.ArchiveFileUploadValidation::MAX_FILE_SIZE_BYTES,
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'folder_id.required' => 'يرجى تحديد المجلد المراد رفع الملفات إليه.',
            'folder_id.integer' => 'معرف المجلد يجب أن يكون رقما صحيحا.',
            'folder_id.exists' => 'المجلد المحدد غير موجود.',

            'files.required' => 'يرجى إرسال بيانات ملف واحد على الأقل لطلب رابط الرفع.',
            'files.array' => 'حقل الملفات files غير صالح.',
            'files.min' => 'يرجى إرسال بيانات ملف واحد على الأقل.',
            'files.max' => 'لا يمكن طلب روابط رفع لأكثر من 20 ملفا في الطلب الواحد.',

            'files.*.required' => 'بيانات أحد الملفات غير صالحة.',
            'files.*.array' => 'يجب أن يكون كل عنصر في files كائناً يحتوي على بيانات الملف.',
            'files.*.original_name.required' => 'اسم الملف original_name مطلوب.',
            'files.*.original_name.max' => 'اسم الملف يجب ألا يتجاوز 255 حرفا.',
            'files.*.original_name.not_regex' => 'اسم الملف يحتوي على رموز مسار غير مسموحة.',
            'files.*.mime_type.max' => 'نوع الملف mime_type يجب ألا يتجاوز 150 حرفا.',
            'files.*.size.integer' => 'حجم الملف يجب أن يكون رقما صحيحا بالبايت.',
            'files.*.size.min' => 'حجم الملف يجب أن يكون أكبر من 0 بايت.',
            'files.*.size.max' => 'حجم الملف الواحد يجب ألا يتجاوز 50 ميجابايت.',
        ];
    }

    public function toDTO(): PresignArchiveUploadsDTO
    {
        /** @var list<array{original_name: string, mime_type?: string|null, size?: int|null}> $rawFiles */
        $rawFiles = $this->validated('files');

        $items = array_map(
            static fn (array $item): PresignArchiveFileItemDTO => new PresignArchiveFileItemDTO(
                originalName: trim($item['original_name']),
                mimeType: isset($item['mime_type']) ? trim((string) $item['mime_type']) : null,
                size: isset($item['size']) ? (int) $item['size'] : null,
            ),
            $rawFiles
        );

        return new PresignArchiveUploadsDTO(
            folderId: (int) $this->validated('folder_id'),
            files: array_values($items),
        );
    }
}
