<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class TurnRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $maxKb = (int) ceil((int) config('voice.max_audio_bytes', 10 * 1024 * 1024) / 1024);

        return [
            'session_id' => ['required', 'integer', 'exists:test_sessions,id'],
            'transcript_text' => ['nullable', 'string', 'max:4000', 'required_without:audio'],
            'audio' => ['nullable', 'file', "max:{$maxKb}", 'required_without:transcript_text'],
            'language_hint' => ['nullable', 'string', 'max:16'],
            'stt_confidence' => ['nullable', 'numeric', 'min:0', 'max:1'],
            'stt_ms' => ['nullable', 'integer', 'min:0', 'max:120000'],
        ];
    }
}
