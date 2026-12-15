<?php

namespace App\Services\Voice\Providers;

use App\Services\Voice\Contracts\TextToSpeechProvider;
use App\Services\Voice\Exceptions\ProviderException;
use App\Services\Voice\Exceptions\UnsupportedLanguageException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class OpenAiCompatibleTextToSpeech implements TextToSpeechProvider
{
    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(private readonly array $config = [])
    {
    }

    public function synthesize(string $text, string $language): array
    {
        $baseUrl = rtrim((string) ($this->config['base_url'] ?? ''), '/');
        if ($baseUrl === '') {
            throw new ProviderException('OpenAI-compatible TTS base_url is not configured.');
        }

        $apiKey = trim((string) ($this->config['api_key'] ?? ''));
        $requireKey = (bool) ($this->config['require_api_key'] ?? str_contains($baseUrl, 'api.openai.com'));
        if ($requireKey && $apiKey === '') {
            throw new ProviderException('OpenAI-compatible TTS API key is not configured.');
        }

        $voice = $this->resolveVoice($language);
        if ($voice === null) {
            throw new UnsupportedLanguageException($language, "No OpenAI-compatible TTS voice configured for language '{$language}'.");
        }

        $format = strtolower((string) ($this->config['response_format'] ?? 'mp3'));
        $timeout = (int) ($this->config['timeout_seconds'] ?? 20);
        $endpoint = "{$baseUrl}/v1/audio/speech";

        try {
            $request = Http::timeout($timeout)->withHeaders([
                'Content-Type' => 'application/json',
            ]);

            if ($apiKey !== '') {
                $request = $request->withToken($apiKey);
            }

            $verifyPath = $this->resolveCaBundle();
            if ($verifyPath !== null) {
                $request = $request->withOptions(['verify' => $verifyPath]);
            }

            $response = $request->post($endpoint, [
                'model' => (string) ($this->config['model'] ?? 'tts-1'),
                'input' => $text,
                'voice' => $voice,
                'speed' => (float) ($this->config['speed'] ?? 1.0),
                'response_format' => $format,
            ]);
        } catch (ConnectionException $e) {
            throw new ProviderException('Unable to reach OpenAI-compatible TTS endpoint: '.$e->getMessage());
        }

        if (! $response->successful()) {
            throw new ProviderException("OpenAI-compatible TTS request failed with HTTP {$response->status()}.");
        }

        $audio = $response->body();
        if ($audio === '') {
            throw new ProviderException('OpenAI-compatible TTS returned empty audio.');
        }

        return [
            'audio' => $audio,
            'mime' => $this->mimeForFormat($format),
        ];
    }

    private function resolveVoice(string $language): ?string
    {
        $voices = (array) ($this->config['voices'] ?? []);
        $normalized = strtolower(trim($language));
        $base = explode('-', $normalized)[0];

        foreach ([$normalized, $base, 'default'] as $key) {
            if ($key !== '' && isset($voices[$key]) && trim((string) $voices[$key]) !== '') {
                return trim((string) $voices[$key]);
            }
        }

        return null;
    }

    private function mimeForFormat(string $format): string
    {
        return match ($format) {
            'wav' => 'audio/wav',
            'opus' => 'audio/opus',
            'aac' => 'audio/aac',
            'flac' => 'audio/flac',
            'pcm' => 'audio/pcm',
            default => 'audio/mpeg',
        };
    }

    private function resolveCaBundle(): ?string
    {
        $configured = (string) ($this->config['ca_bundle'] ?? '');
        if ($configured !== '' && is_file($configured)) {
            return $configured;
        }

        $iniCa = (string) ini_get('curl.cainfo');
        if ($iniCa !== '' && is_file($iniCa)) {
            return null;
        }

        $xamppBundle = 'C:\\xampp\\apache\\bin\\curl-ca-bundle.crt';
        return is_file($xamppBundle) ? $xamppBundle : null;
    }
}
