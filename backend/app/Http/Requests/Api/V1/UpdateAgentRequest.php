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
            'greeting' => ['nullable', 'string', 'max:1000'],
            'system_instructions' => ['nullable', 'string', 'max:8000'],
            'persona_role' => ['nullable', 'string', 'max:2000'],
            'mission_goal' => ['nullable', 'string', 'max:4000'],
            'conversation_style' => ['nullable', 'string', 'max:4000'],
            'guardrails' => ['nullable', 'string', 'max:4000'],
            'knowledge_context' => ['nullable', 'string', 'max:12000'],
            'opening_style' => ['sometimes', 'string', Rule::in(['open_welcome', 'adaptive'])],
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
