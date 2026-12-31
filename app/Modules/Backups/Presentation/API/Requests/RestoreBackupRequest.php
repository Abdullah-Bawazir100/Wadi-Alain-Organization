<?php

namespace App\Modules\Backups\Presentation\API\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class RestoreBackupRequest extends FormRequest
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
            'confirm' => ['required', 'accepted'],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'confirm.required' => 'يجب تأكيد عملية استعادة النسخة الاحتياطية صراحةً (confirm: true).',
            'confirm.accepted' => 'يجب إرسال confirm بقيمة true للمتابعة في استعادة النسخة الاحتياطية.',
            'name.*' => 'اسم النسخة الاحتياطية المطلوب استعادتها غير صالح.',
        ];
    }
}
