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
        $this->normalizeIdList('user_ids');
        $this->normalizeIdList('role_ids');
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'user_ids' => ['required', 'array', 'min:1'],
            'user_ids.*' => ['required', 'integer', 'distinct', 'exists:users,id'],
            'role_ids' => ['required', 'array', 'min:1'],
            'role_ids.*' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('roles', 'id')
                    ->where('guard_name', SystemPermission::GUARD)
                    ->where('is_template', true),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'user_ids.required' => 'يجب تحديد مستخدم واحد على الأقل.',
            'user_ids.array' => 'المستخدمون المحددون يجب أن يكونوا على شكل مصفوفة.',
            'user_ids.min' => 'يجب تحديد مستخدم واحد على الأقل.',
            'user_ids.*.required' => 'معرف المستخدم مطلوب.',
            'user_ids.*.integer' => 'معرف المستخدم يجب أن يكون رقما صحيحا.',
            'user_ids.*.distinct' => 'لا يمكن تكرار نفس المستخدم أكثر من مرة.',
            'user_ids.*.exists' => 'أحد المستخدمين المحددين غير موجود.',

            'role_ids.required' => 'يجب تحديد قالب واحد على الأقل لإسناده للمستخدمين.',
            'role_ids.array' => 'القوالب المحددة يجب أن تكون على شكل مصفوفة.',
            'role_ids.min' => 'يجب تحديد قالب واحد على الأقل.',
            'role_ids.*.required' => 'معرف القالب مطلوب.',
            'role_ids.*.integer' => 'معرف القالب يجب أن يكون رقما صحيحا.',
            'role_ids.*.distinct' => 'لا يمكن تكرار نفس القالب أكثر من مرة.',
            'role_ids.*.exists' => 'أحد القوالب المحددة غير موجود.',
        ];
    }

    /**
     * @return list<int>
     */
    public function resolvedUserIds(): array
    {
        /** @var list<int|string> $userIds */
        $userIds = $this->validated('user_ids', []);

        return array_values(array_unique(array_map('intval', $userIds)));
    }

    /**
     * @return list<int>
     */
    public function resolvedRoleIds(): array
    {
        /** @var list<int|string> $roleIds */
        $roleIds = $this->validated('role_ids', []);

        return array_values(array_unique(array_map('intval', $roleIds)));
    }

    private function normalizeIdList(string $key): void
    {
        if (! $this->has($key)) {
            return;
        }

        $raw = $this->input($key);

        if (is_int($raw)) {
            $this->merge([$key => [$raw]]);

            return;
        }

        if (! is_string($raw)) {
            return;
        }

        $trimmed = trim($raw);

        if ($trimmed === '') {
            $this->merge([$key => []]);

            return;
        }

        if (str_starts_with($trimmed, '[') && str_ends_with($trimmed, ']')) {
            $decoded = json_decode($trimmed, true);

            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                $this->merge([$key => $decoded]);

                return;
            }
        }

        if (preg_match('/^\d+(\s*,\s*\d+)*$/', $trimmed) === 1) {
            $this->merge([
                $key => array_map(
                    static fn (string $part): int => (int) trim($part),
                    explode(',', $trimmed)
                ),
            ]);
        }
    }
}
