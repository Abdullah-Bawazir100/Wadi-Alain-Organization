<?php

namespace App\Modules\AI\Presentation\API\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateConversationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $allowedProviders = (array) config('ai.assistant.allowed_providers', ['gemini', 'openai', 'anthropic']);

        return [
            'title' => ['nullable', 'string', 'max:120'],
            'provider' => ['nullable', 'string', Rule::in($allowedProviders)],
            'model' => ['nullable', 'string', 'max:120'],
        ];
    }
}
