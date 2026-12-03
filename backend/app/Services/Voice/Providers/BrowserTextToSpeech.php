<?php

namespace App\Services\Voice\Providers;

use App\Services\Voice\Contracts\TextToSpeechProvider;
use App\Services\Voice\Exceptions\UnsupportedLanguageException;

/**
 * Browser-mode TTS adapter.
 *
 * In Phase 1, text-to-speech runs client-side via the browser's speechSynthesis API.
 * Server-side audio synthesis can be enabled later by configuring a TTS driver in config/voice.php.
 */
class BrowserTextToSpeech implements TextToSpeechProvider
{
    public function synthesize(string $text, string $language): array
    {
        if (trim($language) === '') {
            throw new UnsupportedLanguageException($language);
        }

        return [
            'audio' => '',
            'mime' => 'text/plain',
        ];
    }
}
