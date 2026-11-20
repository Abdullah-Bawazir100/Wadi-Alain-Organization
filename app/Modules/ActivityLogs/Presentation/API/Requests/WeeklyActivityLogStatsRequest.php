<?php

namespace App\Modules\ActivityLogs\Presentation\API\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class WeeklyActivityLogStatsRequest extends FormRequest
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
            'module' => ['sometimes', 'nullable', 'string', 'max:100'],
            'log_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'date' => ['sometimes', 'date_format:Y-m-d'],
            'week_offset' => ['sometimes', 'integer', 'min:0', 'max:520'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'date.date_format' => 'التاريخ يجب أن يكون بصيغة YYYY-MM-DD مثل 2026-11-14.',
            'week_offset.integer' => 'رقم الأسبوع السابق يجب أن يكون رقما صحيحا.',
            'week_offset.min' => 'رقم الأسبوع السابق يجب أن يكون 0 أو أكبر.',
            'week_offset.max' => 'رقم الأسبوع السابق كبير جدا.',
        ];
    }
}
