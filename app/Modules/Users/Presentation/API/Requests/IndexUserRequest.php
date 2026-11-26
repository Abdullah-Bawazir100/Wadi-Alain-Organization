<?php

namespace App\Modules\Users\Presentation\API\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class IndexUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('department_id')) {
            $rawDepartmentId = $this->input('department_id');

            if (is_string($rawDepartmentId)) {
                $trimmed = mb_strtolower(trim($rawDepartmentId));

                if ($trimmed === '' || in_array($trimmed, ['all', 'الكل'], true)) {
                    $this->merge(['department_id' => null]);
                }
            }
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status' => ['sometimes', 'string', 'in:all,active,inactive'],
            'department_id' => ['sometimes', 'nullable', 'integer', 'min:1', 'exists:departments,id'],
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.in' => 'حالة الفلترة يجب أن تكون all أو active أو inactive.',
            'department_id.integer' => 'معرف القسم يجب أن يكون رقما صحيحا.',
            'department_id.min' => 'معرف القسم غير صالح.',
            'department_id.exists' => 'القسم المحدد غير موجود.',
            'search.string' => 'نص البحث يجب أن يكون نصا.',
            'search.max' => 'نص البحث يجب ألا يتجاوز 255 حرفا.',
            'per_page.integer' => 'عدد العناصر في الصفحة يجب أن يكون رقما صحيحا.',
            'per_page.min' => 'عدد العناصر في الصفحة يجب أن يكون 1 على الأقل.',
            'per_page.max' => 'عدد العناصر في الصفحة يجب ألا يتجاوز 100.',
        ];
    }
}
