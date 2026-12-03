<?php

namespace App\Services\Voice\Exceptions;

use RuntimeException;

class UnsupportedLanguageException extends RuntimeException
{
    public function __construct(public readonly string $language, string $message = '')
    {
        parent::__construct($message !== '' ? $message : "Unsupported TTS language: {$language}");
    }
}
