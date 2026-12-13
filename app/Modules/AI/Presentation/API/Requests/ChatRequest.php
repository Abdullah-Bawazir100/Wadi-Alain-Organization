<?php

namespace App\Modules\AI\Presentation\API\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ChatRequest extends FormRequest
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
        $maxMessageLength = max(100, (int) config('ai.assistant.max_message_length', 4000));
        $allowedProviders = (array) config('ai.assistant.allowed_providers', ['gemini', 'openai', 'anthropic']);

        return [
            'message' => ['required', 'string', 'min:1', "max:{$maxMessageLength}"],
            'conversation_id' => ['nullable', 'string', 'max:36'],
            'provider' => ['nullable', 'string', Rule::in($allowedProviders)],
            'model' => ['nullable', 'string', 'max:120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'message.required' => 'يرجى إدخال نص الرسالة.',
            'message.string' => 'نص الرسالة يجب أن يكون نصًا صالحًا.',
            'message.max' => 'نص الرسالة تجاوز الحد الأقصى المسموح به.',
            'provider.in' => 'مزود الذكاء الاصطناعي المحدد غير مدعوم.',
        ];
    }
}
