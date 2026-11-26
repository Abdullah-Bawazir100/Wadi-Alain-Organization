<?php

namespace App\Modules\Users\Presentation\API\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        if ($this->has('name') && is_string($this->input('name'))) {
            $normalized['name'] = trim($this->input('name'));
        }

        if ($this->has('phone') && is_string($this->input('phone'))) {
            $normalized['phone'] = trim($this->input('phone'));
        }

        if ($this->has('email') && is_string($this->input('email'))) {
            $trimmedEmail = trim($this->input('email'));
            $normalized['email'] = $trimmedEmail !== '' ? $trimmedEmail : null;
        }

        if ($normalized !== []) {
            $this->merge($normalized);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'phone' => [
                'required',
                'string',
                'max:20',
                'unique:users,phone',
                'unique:users,user_name',
            ],
            'email' => ['nullable', 'email', 'max:255', 'unique:users,email'],
            'department_id' => [
                'nullable',
                'integer',
                Rule::exists('departments', 'id')->where('is_active', true),
            ],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'إسم المستخدم مطلوب.',
            'name.string' => 'إسم المستخدم يجب أن يكون نصا.',
            'name.max' => 'إسم المستخدم يجب ألا يتجاوز 255 حرفا.',

            'phone.required' => 'رقم الهاتف مطلوب.',
            'phone.string' => 'رقم الهاتف يجب أن يكون نصا.',
            'phone.max' => 'رقم الهاتف يجب ألا يتجاوز 20 خانة.',
            'phone.unique' => 'رقم الهاتف مسجل بالفعل.',

            'email.email' => 'صيغة البريد الإلكتروني غير صحيحة.',
            'email.max' => 'البريد الإلكتروني يجب ألا يتجاوز 255 حرفا.',
            'email.unique' => 'البريد الإلكتروني مسجل بالفعل.',

            'department_id.integer' => 'معرف القسم يجب أن يكون رقما صحيحا.',
            'department_id.exists' => 'القسم المحدد غير موجود أو غير نشط.',

            'is_active.boolean' => 'حالة المستخدم يجب أن تكون نشط أو غير نشط.',
        ];
    }
}
