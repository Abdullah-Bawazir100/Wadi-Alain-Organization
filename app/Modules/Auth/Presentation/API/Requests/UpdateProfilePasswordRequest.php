<?php

namespace App\Modules\Auth\Presentation\API\Requests;

use App\Shared\Settings\Contracts\SecuritySettingsProviderInterface;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateProfilePasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        if (! $this->has('new_password') && $this->has('password')) {
            $normalized['new_password'] = $this->input('password');
        }

        if (! $this->has('new_password_confirmation') && $this->has('password_confirmation')) {
            $normalized['new_password_confirmation'] = $this->input('password_confirmation');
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
        $minLength = $this->passwordMinLength();

        return [
            'new_password' => ['required', 'string', "min:{$minLength}", 'confirmed'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'new_password.required' => 'كلمة المرور الجديدة مطلوبة.',
            'new_password.string' => 'كلمة المرور الجديدة يجب أن تكون نصا.',
            'new_password.min' => $this->passwordMinLengthMessage(),
            'new_password.confirmed' => 'تأكيد كلمة المرور الجديدة غير متطابق.',
        ];
    }

    private function passwordMinLength(): int
    {
        if (app()->bound(SecuritySettingsProviderInterface::class)) {
            return max(6, app(SecuritySettingsProviderInterface::class)->passwordMinLength());
        }

        return max(6, (int) config('auth.password_min_length', 8));
    }

    private function passwordMinLengthMessage(): string
    {
        $min = $this->passwordMinLength();
        $unit = $min <= 10 ? 'أحرف' : 'حرفا';

        return "كلمة المرور الجديدة يجب ألا تقل عن {$min} {$unit}.";
    }
}
