<?php

namespace App\Services\Voice\Contracts;

interface SpeechToTextProvider
{
    /**
     * Transcribe an audio file into text with detected language and confidence.
     *
     * @return array{text: string, language: string, confidence: float}
     */
    public function transcribe(string $audioPath): array;
}
