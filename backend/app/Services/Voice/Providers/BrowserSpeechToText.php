<?php

namespace App\Services\Voice\Providers;

use App\Services\Voice\Contracts\SpeechToTextProvider;
use App\Services\Voice\Exceptions\ProviderException;

/**
 * Browser-mode STT adapter.
 *
 * In Phase 1, speech-to-text runs client-side via the browser's Web Speech API
 * (SpeechRecognition / webkitSpeechRecognition). Server-side audio transcription
 * can be enabled later by configuring a cloud/local STT driver in config/voice.php.
 */
class BrowserSpeechToText implements SpeechToTextProvider
{
    public function transcribe(string $audioPath): array
    {
        throw new ProviderException(
            'Server-side audio transcription is not enabled in browser STT mode. Send transcript_text or configure a server STT provider.'
        );
    }
}
