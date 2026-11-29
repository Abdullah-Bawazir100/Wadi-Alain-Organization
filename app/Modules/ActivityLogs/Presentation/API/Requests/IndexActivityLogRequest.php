<?php

namespace App\Modules\ActivityLogs\Presentation\API\Requests;

use App\Shared\ActivityLog\Enums\ActivityEvent;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class IndexActivityLogRequest extends FormRequest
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
            'period' => ['sometimes', 'string', 'in:all,today,week,month'],
            'module' => ['sometimes', 'nullable', 'string', 'max:100'],
            'log_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'event' => [
                'sometimes',
                'nullable',
                'string',
                'max:100',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value)) {
                        return;
                    }

                    $trimmed = trim($value);

                    if ($trimmed === '' || ActivityEvent::isAllValue($trimmed)) {
                        return;
                    }

                    if (ActivityEvent::resolve($trimmed) === null) {
                        $fail('نوع العملية غير صالح. الأنواع المدعومة هي: '.implode('، ', ActivityEvent::values()).'.');
                    }
                },
            ],
            'subject_id' => ['sometimes', 'integer', 'min:1'],
            'causer_id' => ['sometimes', 'integer', 'min:1'],
            'from_date' => ['sometimes', 'date'],
            'to_date' => ['sometimes', 'date', 'after_or_equal:from_date'],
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
            'period.in' => 'نوع الفلترة الزمنية يجب أن يكون all أو today أو week أو month.',
            'from_date.date' => 'تاريخ البداية يجب أن يكون تاريخا صحيحا.',
            'to_date.date' => 'تاريخ النهاية يجب أن يكون تاريخا صحيحا.',
            'to_date.after_or_equal' => 'تاريخ النهاية يجب أن يكون مساويا أو بعد تاريخ البداية.',
            'subject_id.integer' => 'معرف السجل يجب أن يكون رقما صحيحا.',
            'causer_id.integer' => 'معرف المستخدم يجب أن يكون رقما صحيحا.',
            'per_page.integer' => 'عدد العناصر في الصفحة يجب أن يكون رقما صحيحا.',
            'per_page.min' => 'عدد العناصر في الصفحة يجب أن يكون 1 على الأقل.',
            'per_page.max' => 'عدد العناصر في الصفحة يجب ألا يتجاوز 100.',
        ];
    }
}
