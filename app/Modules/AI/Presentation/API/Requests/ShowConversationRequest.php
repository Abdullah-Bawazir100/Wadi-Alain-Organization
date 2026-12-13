<?php

namespace App\Modules\AI\Presentation\API\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ShowConversationRequest extends FormRequest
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
        return [
            'limit' => ['nullable', 'integer', 'min:1', 'max:200'],
        ];
    }
}
