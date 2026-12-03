<?php

namespace App\Services\Voice\Providers;

use App\Services\Voice\Contracts\LLMProvider;
use App\Services\Voice\Exceptions\ProviderException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class GeminiLLM implements LLMProvider
{
    public function __construct(
        private readonly string $apiKey,
        private readonly string $model = 'gemini-3.5-flash-lite',
        private readonly string $baseUrl = 'https://generativelanguage.googleapis.com/v1beta',
        private readonly int $timeoutSeconds = 25,
        private readonly string $caBundle = '',
    ) {
    }

    public function generate(array $messages, string $systemPrompt): string
    {
        if (trim($this->apiKey) === '') {
            throw new ProviderException('Gemini API key is not configured.');
        }

        $contents = [];
        foreach ($messages as $message) {
            $role = ($message['role'] ?? 'user') === 'assistant' ? 'model' : 'user';
            $text = (string) ($message['content'] ?? '');
            if ($text === '') {
                continue;
            }
            $contents[] = [
                'role' => $role,
                'parts' => [['text' => $text]],
            ];
        }

        $endpoint = sprintf(
            '%s/models/%s:generateContent',
            rtrim($this->baseUrl, '/'),
            $this->model
        );

        try {
            $request = Http::timeout($this->timeoutSeconds)
                ->withHeaders([
                    'x-goog-api-key' => $this->apiKey,
                    'Content-Type' => 'application/json',
                ]);

            $verifyPath = $this->resolveCaBundle();
            if ($verifyPath !== null) {
                $request = $request->withOptions(['verify' => $verifyPath]);
            }

            $response = $request->post($endpoint, [
                    'system_instruction' => [
                        'parts' => [['text' => $systemPrompt]],
                    ],
                    'contents' => $contents,
                    'generationConfig' => [
                        'temperature' => 0.15,
                        'responseMimeType' => 'application/json',
                    ],
                ]);
        } catch (ConnectionException $e) {
            throw new ProviderException('Unable to reach Gemini API: '.$e->getMessage());
        }

        if (! $response->successful()) {
            $status = $response->status();
            $apiMessage = $response->json('error.message');
            $detail = is_string($apiMessage) && $apiMessage !== '' ? " ({$apiMessage})" : '';
            throw new ProviderException("Gemini API request failed with HTTP {$status}{$detail}.");
        }

        $text = $response->json('candidates.0.content.parts.0.text');
        if (! is_string($text) || trim($text) === '') {
            throw new ProviderException('Gemini API returned an empty response.');
        }

        return $text;
    }

    public function modelName(): string
    {
        return $this->model;
    }

    private function resolveCaBundle(): ?string
    {
        if ($this->caBundle !== '' && is_file($this->caBundle)) {
            return $this->caBundle;
        }

        $iniCa = (string) ini_get('curl.cainfo');
        if ($iniCa !== '' && is_file($iniCa)) {
            return null;
        }

        $xamppBundle = 'C:\\xampp\\apache\\bin\\curl-ca-bundle.crt';
        if (is_file($xamppBundle)) {
            return $xamppBundle;
        }

        return null;
    }
}
