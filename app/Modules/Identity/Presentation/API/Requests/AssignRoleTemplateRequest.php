<?php

namespace App\Modules\Identity\Presentation\API\Requests;

use App\Modules\Identity\Domain\Enums\SystemPermission;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AssignRoleTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (! $this->has('role_ids')) {
            return;
        }

        $raw = $this->input('role_ids');

        if (is_int($raw)) {
            $this->merge(['role_ids' => [$raw]]);

            return;
        }

        if (! is_string($raw)) {
            return;
        }

        $trimmed = trim($raw);

        if ($trimmed === '') {
            $this->merge(['role_ids' => []]);

            return;
        }

        if (str_starts_with($trimmed, '[') && str_ends_with($trimmed, ']')) {
            $decoded = json_decode($trimmed, true);

            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                $this->merge(['role_ids' => $decoded]);

                return;
            }
        }

        if (preg_match('/^\d+(\s*,\s*\d+)*$/', $trimmed) === 1) {
            $this->merge([
                'role_ids' => array_map(
                    static fn (string $part): int => (int) trim($part),
                    explode(',', $trimmed)
                ),
            ]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'role_id' => [
                'required_without:role_ids',
                'nullable',
                'integer',
                Rule::exists('roles', 'id')->where('guard_name', SystemPermission::GUARD),
            ],
            'role_ids' => ['required_without:role_id', 'nullable', 'array', 'min:1'],
            'role_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('roles', 'id')->where('guard_name', SystemPermission::GUARD),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'user_id.required' => 'معرف المستخدم مطلوب.',
            'user_id.integer' => 'معرف المستخدم يجب أن يكون رقما صحيحا.',
            'user_id.exists' => 'المستخدم المحدد غير موجود.',

            'role_id.required_without' => 'يجب تحديد القالب أو الدور المراد إسناده للمستخدم.',
            'role_id.integer' => 'معرف الدور يجب أن يكون رقما صحيحا.',
            'role_id.exists' => 'القالب أو الدور المحدد غير موجود.',

            'role_ids.required_without' => 'يجب تحديد القالب أو الدور المراد إسناده للمستخدم.',
            'role_ids.array' => 'الأدوار المحددة يجب أن تكون على شكل مصفوفة.',
            'role_ids.min' => 'يجب تحديد دور واحد على الأقل.',
            'role_ids.*.integer' => 'معرف الدور يجب أن يكون رقما صحيحا.',
            'role_ids.*.distinct' => 'لا يمكن تكرار نفس الدور أكثر من مرة.',
            'role_ids.*.exists' => 'أحد الأدوار المحددة غير موجود.',
        ];
    }

    /**
     * @return list<int>
     */
    public function resolvedRoleIds(): array
    {
        $validated = $this->validated();

        if (! empty($validated['role_ids']) && is_array($validated['role_ids'])) {
            return array_values(array_unique(array_map('intval', $validated['role_ids'])));
        }

        if (isset($validated['role_id'])) {
            return [(int) $validated['role_id']];
        }

        return [];
    }
}
