<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAgentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $allowedProviders = array_keys((array) config('voice.llm.drivers', ['gemini' => [], 'ollama' => []]));

        return [
            'name' => ['sometimes', 'string', 'max:120'],
            'greeting' => ['sometimes', 'string', 'max:1000'],
            'system_instructions' => ['sometimes', 'string', 'max:8000'],
            'llm_provider' => ['sometimes', 'string', Rule::in($allowedProviders)],
            'llm_model' => ['nullable', 'string', 'max:120'],
            'voice_map' => ['sometimes', 'array'],
            'voice_map.*' => ['nullable', 'string', 'max:120'],
            'default_language' => ['sometimes', 'string', 'max:16'],
            'max_reply_sentences' => ['sometimes', 'integer', 'min:1', 'max:10'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
