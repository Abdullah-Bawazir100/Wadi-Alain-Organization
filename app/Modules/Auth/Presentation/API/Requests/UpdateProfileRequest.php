<?php

namespace App\Modules\Auth\Presentation\API\Requests;

use App\Shared\Rules\TrustedEmailRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        foreach (['name', 'phone', 'user_name'] as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $normalized[$field] = trim($this->input($field));
            }
        }

        if ($this->has('email') && is_string($this->input('email'))) {
            $normalized['email'] = strtolower(trim($this->input('email')));
        }

        if ($this->has('image') && ! $this->hasFile('image') && is_string($this->input('image'))) {
            $trimmedImage = mb_strtolower(trim($this->input('image')));

            if ($trimmedImage === '' || $trimmedImage === 'null') {
                $normalized['image'] = null;
            }
        }

        if ($this->has('remove_image') && is_string($this->input('remove_image'))) {
            $parsedRemoveImage = filter_var($this->input('remove_image'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

            if ($parsedRemoveImage !== null) {
                $normalized['remove_image'] = $parsedRemoveImage;
            }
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
        $userId = $this->user()?->id;

        return [
            'name' => ['sometimes', 'string', 'max:255'],
            'phone' => [
                'sometimes',
                'string',
                'max:20',
                Rule::unique('users', 'phone')->ignore($userId),
            ],
            'user_name' => [
                'sometimes',
                'string',
                'min:3',
                'max:100',
                Rule::unique('users', 'user_name')->ignore($userId),
            ],
            'email' => [
                'sometimes',
                'required',
                'string',
                'max:255',
                'email:rfc,spoof',
                new TrustedEmailRule,
                Rule::unique('users', 'email')->ignore($userId),
            ],
            'image' => ['sometimes', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'remove_image' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.string' => 'إسم المستخدم يجب أن يكون نصا.',
            'name.max' => 'إسم المستخدم يجب ألا يتجاوز 255 حرفا.',

            'phone.string' => 'رقم الهاتف يجب أن يكون نصا.',
            'phone.max' => 'رقم الهاتف يجب ألا يتجاوز 20 خانة.',
            'phone.unique' => 'رقم الهاتف مسجل لحساب آخر بالفعل.',

            'user_name.string' => 'اسم المستخدم يجب أن يكون نصا.',
            'user_name.min' => 'اسم المستخدم يجب ألا يقل عن 3 أحرف.',
            'user_name.max' => 'اسم المستخدم يجب ألا يتجاوز 100 حرف.',
            'user_name.unique' => 'اسم المستخدم مسجل لحساب آخر بالفعل.',

            'email.required' => 'لا يمكن ترك البريد الإلكتروني فارغاً.',
            'email.string' => 'البريد الإلكتروني يجب أن يكون نصا.',
            'email.max' => 'البريد الإلكتروني يجب ألا يتجاوز 255 حرفا.',
            'email.email' => 'صيغة البريد الإلكتروني غير صحيحة أو مشبوهة.',
            'email.unique' => 'البريد الإلكتروني مسجل لحساب آخر بالفعل.',

            'image.image' => 'الملف المرفوع يجب أن يكون صورة صالحة.',
            'image.mimes' => 'صيغة الصورة غير مدعومة. الصيغ المسموحة هي: jpg، jpeg، png، webp.',
            'image.max' => 'حجم الصورة يجب ألا يتجاوز 5 ميجابايت.',

            'remove_image.boolean' => 'خيار حذف الصورة يجب أن يكون قيمة منطقية.',
        ];
    }
}
