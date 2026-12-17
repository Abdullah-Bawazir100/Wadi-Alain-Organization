<?php

namespace App\Modules\Users\Presentation\API\Requests;

use App\Modules\Identity\Domain\Enums\SystemPermission;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

abstract class BaseUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        if ($this->has('role_ids') && ! $this->user()?->can(SystemPermission::USERS_ASSIGN_ROLES->value)) {
            return false;
        }

        return true;
    }

    /**
     * Normalize fields common to user creation and update requests.
     *
     * @return array{normalized: array<string, mixed>, trimmed_phone: ?string}
     */
    protected function normalizeCommonUserInputs(): array
    {
        $normalized = [];
        $trimmedPhone = null;

        if ($this->has('name') && is_string($this->input('name'))) {
            $normalized['name'] = trim($this->input('name'));
        }

        if ($this->has('phone') && is_string($this->input('phone'))) {
            $trimmedPhone = trim($this->input('phone'));
            $normalized['phone'] = $trimmedPhone;
        }

        if ($this->has('user_name') && is_string($this->input('user_name')) && trim($this->input('user_name')) !== '') {
            $normalized['user_name'] = trim($this->input('user_name'));
        } elseif ($trimmedPhone !== null && $trimmedPhone !== '') {
            $normalized['user_name'] = $trimmedPhone;
        }

        if ($this->has('email') && is_string($this->input('email'))) {
            $trimmedEmail = trim($this->input('email'));
            $normalized['email'] = $trimmedEmail !== '' ? $trimmedEmail : null;
        }

        foreach (['department_ids', 'role_ids'] as $arrayField) {
            if ($this->has($arrayField)) {
                $parsed = $this->normalizeIdsInput($this->input($arrayField));

                if ($parsed !== null) {
                    $normalized[$arrayField] = $parsed;
                }
            }
        }

        return [
            'normalized' => $normalized,
            'trimmed_phone' => $trimmedPhone,
        ];
    }

    /**
     * Normalize ID lists from JSON arrays, JSON-encoded strings ("[1,2]"), comma-separated strings ("1,2"), or integers.
     *
     * @return array<int, mixed>|null
     */
    protected function normalizeIdsInput(mixed $raw): ?array
    {
        if (is_array($raw)) {
            return $raw;
        }

        if (is_int($raw)) {
            return [$raw];
        }

        if (! is_string($raw)) {
            return null;
        }

        $trimmed = trim($raw);

        if ($trimmed === '') {
            return [];
        }

        if (str_starts_with($trimmed, '[') && str_ends_with($trimmed, ']')) {
            $decoded = json_decode($trimmed, true);

            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                return $decoded;
            }
        }

        if (preg_match('/^\d+(\s*,\s*\d+)*$/', $trimmed) === 1) {
            return array_map(
                static fn (string $part): int => (int) trim($part),
                explode(',', $trimmed)
            );
        }

        return null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    protected function sharedUserRules(): array
    {
        return [
            'image' => ['sometimes', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'department_ids' => ['sometimes', 'nullable', 'array'],
            'department_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('departments', 'id')->where('is_active', true),
            ],
            'department_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('departments', 'id')->where('is_active', true),
            ],
            'role_ids' => ['sometimes', 'nullable', 'array'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function sharedUserMessages(): array
    {
        return [
            'name.string' => 'إسم المستخدم يجب أن يكون نصا.',
            'name.max' => 'إسم المستخدم يجب ألا يتجاوز 255 حرفا.',

            'phone.string' => 'رقم الهاتف يجب أن يكون نصا.',
            'phone.max' => 'رقم الهاتف يجب ألا يتجاوز 20 خانة.',
            'phone.unique' => 'رقم الهاتف مسجل بالفعل.',

            'user_name.string' => 'اسم المستخدم يجب أن يكون نصا.',
            'user_name.min' => 'اسم المستخدم يجب ألا يقل عن 3 أحرف.',
            'user_name.max' => 'اسم المستخدم يجب ألا يتجاوز 100 حرف.',
            'user_name.unique' => 'اسم المستخدم مسجل بالفعل.',

            'email.email' => 'صيغة البريد الإلكتروني غير صحيحة.',
            'email.max' => 'البريد الإلكتروني يجب ألا يتجاوز 255 حرفا.',
            'email.unique' => 'البريد الإلكتروني مسجل بالفعل.',

            'image.image' => 'الملف المرفوع يجب أن يكون صورة صالحة.',
            'image.mimes' => 'صيغة الصورة غير مدعومة. الصيغ المسموحة هي: jpg، jpeg، png، webp.',
            'image.max' => 'حجم الصورة يجب ألا يتجاوز 5 ميجابايت.',

            'department_ids.array' => 'الأقسام المحددة يجب أن تكون على شكل مصفوفة.',
            'department_ids.*.integer' => 'معرف القسم يجب أن يكون رقما صحيحا.',
            'department_ids.*.distinct' => 'لا يمكن تكرار نفس القسم أكثر من مرة.',
            'department_ids.*.exists' => 'أحد الأقسام المحددة غير موجود أو غير نشط.',

            'department_id.integer' => 'معرف القسم يجب أن يكون رقما صحيحا.',
            'department_id.exists' => 'القسم المحدد غير موجود أو غير نشط.',

            'role_ids.array' => 'الأدوار المحددة يجب أن تكون على شكل مصفوفة.',
            'role_ids.*.integer' => 'معرف الدور يجب أن يكون رقما صحيحا.',
            'role_ids.*.distinct' => 'لا يمكن تكرار نفس الدور أكثر من مرة.',
            'role_ids.*.exists' => 'أحد الأدوار المحددة غير موجود.',
        ];
    }
}
