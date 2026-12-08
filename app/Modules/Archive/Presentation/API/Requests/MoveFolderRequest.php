<?php

namespace App\Modules\Archive\Presentation\API\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MoveFolderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $all = $this->all();

        if (! array_key_exists('target_parent_id', $all) && array_key_exists('parent_id', $all)) {
            $this->merge([
                'target_parent_id' => $this->input('parent_id'),
            ]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'target_parent_id' => [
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

            if (! array_key_exists('target_parent_id', $all) && ! array_key_exists('parent_id', $all)) {
                $validator->errors()->add('target_parent_id', 'يرجى تحديد المجلد الهدف (target_parent_id) لنقل المجلد إليه.');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'target_parent_id.integer' => 'معرف المجلد الهدف يجب أن يكون رقما صحيحا أو فارغا للنقل إلى الجذر.',
            'target_parent_id.exists' => 'المجلد الهدف المحدد غير موجود.',
        ];
    }
}
