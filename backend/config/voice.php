<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Active Voice Pipeline Drivers
    |--------------------------------------------------------------------------
    |
    | "browser" mode handles STT/TTS client-side via the Web Speech API while
    | keeping the backend contracts and pipeline SRS-compatible for future
    | server-side adapters (Google, Azure, OpenAI, ElevenLabs, etc.).
    |
    */
    'stt' => [
        'default' => env('VOICE_STT_PROVIDER', 'browser'),
        'drivers' => [
            'browser' => [
                'class' => \App\Services\Voice\Providers\BrowserSpeechToText::class,
            ],
        ],
    ],

    'tts' => [
        'default' => env('VOICE_TTS_PROVIDER', 'browser'),
        'drivers' => [
            'browser' => [
                'class' => \App\Services\Voice\Providers\BrowserTextToSpeech::class,
            ],
            'openai_compatible' => [
                'class' => \App\Services\Voice\Providers\OpenAiCompatibleTextToSpeech::class,
                'base_url' => env('OPENAI_TTS_BASE_URL', 'https://api.openai.com'),
                'api_key' => env('OPENAI_TTS_API_KEY', ''),
                'require_api_key' => env('OPENAI_TTS_REQUIRE_KEY', true),
                'model' => env('OPENAI_TTS_MODEL', 'tts-1'),
                'speed' => (float) env('OPENAI_TTS_SPEED', 1.0),
                'response_format' => env('OPENAI_TTS_FORMAT', 'mp3'),
                'timeout_seconds' => (int) env('OPENAI_TTS_TIMEOUT', 20),
                'ca_bundle' => env('VOICE_CA_BUNDLE', ''),
                'voices' => [
                    'en' => env('OPENAI_TTS_VOICE_EN', 'alloy'),
                    'ta' => env('OPENAI_TTS_VOICE_TA', ''),
                    'si' => env('OPENAI_TTS_VOICE_SI', ''),
                    'default' => env('OPENAI_TTS_VOICE_DEFAULT', ''),
                ],
            ],
        ],
    ],

    'llm' => [
        'default' => env('VOICE_LLM_PROVIDER', 'gemini'),
        'timeout_seconds' => (int) env('VOICE_LLM_TIMEOUT', 25),
        'ca_bundle' => env('VOICE_CA_BUNDLE', ''),
        'drivers' => [
            'gemini' => [
                'class' => \App\Services\Voice\Providers\GeminiLLM::class,
                'api_key' => env('GEMINI_API_KEY', ''),
                'model' => env('GEMINI_MODEL', 'gemini-3.5-flash-lite'),
                'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
            ],
            'ollama' => [
                'class' => \App\Services\Voice\Providers\OllamaLLM::class,
                'base_url' => env('OLLAMA_BASE_URL', 'http://localhost:11434'),
                'model' => env('OLLAMA_MODEL', 'llama3.2'),
            ],
        ],
    ],

    'min_stt_confidence' => (float) env('VOICE_MIN_STT_CONFIDENCE', 0.45),
    'max_audio_bytes' => (int) env('VOICE_MAX_AUDIO_BYTES', 10 * 1024 * 1024),
];
