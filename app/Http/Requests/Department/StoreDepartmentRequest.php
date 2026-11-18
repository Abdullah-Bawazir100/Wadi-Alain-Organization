<?php

namespace App\Http\Requests\Department;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Override;

class StoreDepartmentRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required' , 'string' , 'unique:departments,name' , 'max:255'],
            'description' => ['nullable' , 'string']
        ];
    }

    #[Override]
    public function messages()
    {
        return [
            'name.required' => 'إسم القسم مطلوب.',
            'name.string' => 'إسم القسم يجب أن يكون نصا.',
            'name.unique' => 'القسم موجود بالفعل.',

            'description.string' => 'وصف القسم يجب أن يكون نصا.',
        ];
    }
}
