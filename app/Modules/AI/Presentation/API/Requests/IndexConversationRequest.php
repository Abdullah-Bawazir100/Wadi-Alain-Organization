<?php

namespace App\Modules\AI\Presentation\API\Requests;

use Illuminate\Foundation\Http\FormRequest;

class IndexConversationRequest extends FormRequest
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
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ];
    }
}
