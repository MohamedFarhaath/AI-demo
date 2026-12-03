<?php

namespace App\Services\Voice\Providers;

use App\Services\Voice\Contracts\LLMProvider;
use App\Services\Voice\Exceptions\ProviderException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class OllamaLLM implements LLMProvider
{
    public function __construct(
        private readonly string $baseUrl = 'http://localhost:11434',
        private readonly string $model = 'llama3.2',
        private readonly int $timeoutSeconds = 25,
    ) {
    }

    public function generate(array $messages, string $systemPrompt): string
    {
        $chatMessages = [
            ['role' => 'system', 'content' => $systemPrompt],
        ];

        foreach ($messages as $message) {
            $role = ($message['role'] ?? 'user') === 'assistant' ? 'assistant' : 'user';
            $content = (string) ($message['content'] ?? '');
            if ($content === '') {
                continue;
            }
            $chatMessages[] = [
                'role' => $role,
                'content' => $content,
            ];
        }

        $endpoint = rtrim($this->baseUrl, '/').'/api/chat';

        try {
            $response = Http::timeout($this->timeoutSeconds)
                ->post($endpoint, [
                    'model' => $this->model,
                    'messages' => $chatMessages,
                    'stream' => false,
                    'format' => 'json',
                ]);
        } catch (ConnectionException $e) {
            throw new ProviderException('Unable to reach Ollama server (is Ollama running?).');
        }

        if (! $response->successful()) {
            $status = $response->status();
            throw new ProviderException("Ollama request failed with HTTP {$status}.");
        }

        $text = $response->json('message.content');
        if (! is_string($text) || trim($text) === '') {
            throw new ProviderException('Ollama returned an empty response.');
        }

        return $text;
    }

    public function modelName(): string
    {
        return $this->model;
    }
}
