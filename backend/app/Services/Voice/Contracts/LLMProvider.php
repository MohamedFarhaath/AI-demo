<?php

namespace App\Services\Voice\Contracts;

interface LLMProvider
{
    /**
     * Generate a reply given conversation history and a system prompt.
     *
     * @param  array<int, array{role: string, content: string}>  $messages
     */
    public function generate(array $messages, string $systemPrompt): string;
}
