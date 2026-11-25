<?php

namespace App\Modules\Users\Presentation\API\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateUserAttachmentRequest extends FormRequest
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
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:150'],
            'file' => ['sometimes', 'required', 'file', 'mimes:jpg,jpeg,png,webp,pdf,doc,docx', 'max:5120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'اسم المرفق مطلوب.',
            'name.string' => 'اسم المرفق يجب أن يكون نصا.',
            'name.min' => 'اسم المرفق يجب أن لا يقل عن حرفين.',
            'name.max' => 'اسم المرفق يجب ألا يتجاوز 150 حرفا.',
            'file.required' => 'ملف المرفق مطلوب.',
            'file.file' => 'المرفق يجب أن يكون ملفا صالحا.',
            'file.mimes' => 'نوع الملف غير مدعوم. الصيغ المسموحة هي: jpg، jpeg، png، webp، pdf، doc، docx.',
            'file.max' => 'حجم الملف يجب ألا يتجاوز 5 ميجابايت.',
        ];
    }
}
