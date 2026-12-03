<?php

namespace App\Services\Voice\Contracts;

use App\Services\Voice\Exceptions\UnsupportedLanguageException;

interface TextToSpeechProvider
{
    /**
     * Synthesize text into audio bytes for the given language.
     *
     * @return array{audio: string, mime: string}
     *
     * @throws UnsupportedLanguageException
     */
    public function synthesize(string $text, string $language): array;
}
