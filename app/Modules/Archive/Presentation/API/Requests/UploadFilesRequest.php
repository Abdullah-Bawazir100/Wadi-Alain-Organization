<?php

namespace App\Modules\Archive\Presentation\API\Requests;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

class UploadFilesRequest extends FormRequest
{
    private const BLOCKED_EXTENSIONS = [
        'php',
        'phtml',
        'phar',
        'php3',
        'php4',
        'php5',
        'exe',
        'bat',
        'cmd',
        'com',
        'msi',
        'sh',
    ];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Normalize `files` so callers can submit either a single file under `files` or an array of files under `files` / `files[]`.
     *
     * @return array<string, mixed>
     */
    public function validationData(): array
    {
        $data = parent::validationData();

        if (isset($data['files']) && $data['files'] instanceof UploadedFile) {
            $data['files'] = [$data['files']];
        }

        return $data;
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
            'files' => ['required', 'array', 'min:1', 'max:20'],
            'files.*' => [
                'required',
                'file',
                'max:51200',
                static function (string $attribute, mixed $value, Closure $fail): void {
                    if (! $value instanceof UploadedFile) {
                        return;
                    }

                    $ext = strtolower($value->getClientOriginalExtension());

                    if ($ext !== '' && in_array($ext, self::BLOCKED_EXTENSIONS, true)) {
                        $fail('نوع الملف المرفوع غير مسموح به لأسباب أمنية.');
                    }
                },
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

            'files.required' => 'يرجى إرفاق ملف واحد على الأقل في حقل files.',
            'files.array' => 'حقل الملفات files غير صالح.',
            'files.min' => 'يرجى إرفاق ملف واحد على الأقل.',
            'files.max' => 'لا يمكن رفع أكثر من 20 ملفا في الطلب الواحد.',

            'files.*.required' => 'أحد الملفات المرفقة غير صالح.',
            'files.*.file' => 'يجب أن تكون جميع العناصر المرسلة في files ملفات صالحة.',
            'files.*.max' => 'حجم الملف الواحد يجب ألا يتجاوز 50 ميجابايت.',
        ];
    }

    /**
     * @return list<UploadedFile>
     */
    public function uploadedFiles(): array
    {
        $raw = $this->file('files');

        if ($raw instanceof UploadedFile) {
            return [$raw];
        }

        if (! is_array($raw)) {
            return [];
        }

        return array_values(array_filter(
            $raw,
            static fn (mixed $item): bool => $item instanceof UploadedFile
        ));
    }
}
