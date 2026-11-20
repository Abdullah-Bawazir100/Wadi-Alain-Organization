<?php

namespace App\Http\Requests\Department;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateDepartmentRequest extends FormRequest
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
            'name' => ['sometimes' , 'string' , 'unique:departments,name' , 'max:255'],
            'description' => ['sometimes' , 'string'],
            'isActive' => ['sometimes' , 'boolean']
        ];
    }

    public function messages()
    {
        return [
            'name.string' => 'إسم القسم يجب أن يكون نصا.',
            'name.unique' => 'القسم موجود بالفعل.',

            'description.string' => 'وصف القسم يجب أن يكون نصا.',

            'isActive.boolean' => 'حالة القسم يجب أن تكون نشط أو غير نشط.'
        ];
    }
}
