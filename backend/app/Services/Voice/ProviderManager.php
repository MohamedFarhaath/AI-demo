<?php

namespace App\Services\Voice;

use App\Services\Voice\Contracts\LLMProvider;
use App\Services\Voice\Contracts\SpeechToTextProvider;
use App\Services\Voice\Contracts\TextToSpeechProvider;
use App\Services\Voice\Exceptions\ProviderException;
use App\Services\Voice\Providers\GeminiLLM;
use App\Services\Voice\Providers\OllamaLLM;

class ProviderManager
{
    public function stt(?string $driver = null): SpeechToTextProvider
    {
        $driver ??= (string) config('voice.stt.default', 'browser');
        $config = config("voice.stt.drivers.{$driver}");

        if (! is_array($config) || empty($config['class'])) {
            throw new ProviderException("Unknown STT provider: {$driver}");
        }

        $instance = app()->make($config['class'], ['config' => $config]);
        if (! $instance instanceof SpeechToTextProvider) {
            throw new ProviderException("Provider [{$driver}] must implement SpeechToTextProvider.");
        }

        return $instance;
    }

    public function tts(?string $driver = null): TextToSpeechProvider
    {
        $driver ??= (string) config('voice.tts.default', 'browser');
        $config = config("voice.tts.drivers.{$driver}");

        if (! is_array($config) || empty($config['class'])) {
            throw new ProviderException("Unknown TTS provider: {$driver}");
        }

        $instance = app()->make($config['class'], ['config' => $config]);
        if (! $instance instanceof TextToSpeechProvider) {
            throw new ProviderException("Provider [{$driver}] must implement TextToSpeechProvider.");
        }

        return $instance;
    }

    public function llm(?string $driver = null, ?string $modelOverride = null): LLMProvider
    {
        $driver ??= (string) config('voice.llm.default', 'gemini');
        $config = config("voice.llm.drivers.{$driver}");

        if (! is_array($config) || empty($config['class'])) {
            throw new ProviderException("Unknown LLM provider: {$driver}");
        }

        $timeout = (int) config('voice.llm.timeout_seconds', 25);
        $caBundle = (string) config('voice.llm.ca_bundle', '');
        $model = $modelOverride ?: ($config['model'] ?? '');

        $class = $config['class'];
        $instance = match ($class) {
            GeminiLLM::class => new GeminiLLM(
                apiKey: (string) ($config['api_key'] ?? ''),
                model: (string) ($model ?: 'gemini-3.5-flash-lite'),
                baseUrl: (string) ($config['base_url'] ?? 'https://generativelanguage.googleapis.com/v1beta'),
                timeoutSeconds: $timeout,
                caBundle: $caBundle,
            ),
            OllamaLLM::class => new OllamaLLM(
                baseUrl: (string) ($config['base_url'] ?? 'http://localhost:11434'),
                model: (string) ($model ?: 'llama3.2'),
                timeoutSeconds: $timeout,
            ),
            default => app()->make($class, ['config' => array_merge($config, ['model' => $model, 'timeout_seconds' => $timeout])]),
        };

        if (! $instance instanceof LLMProvider) {
            throw new ProviderException("Provider [{$driver}] must implement LLMProvider.");
        }

        return $instance;
    }

    public function activeSttDriver(): string
    {
        return (string) config('voice.stt.default', 'browser');
    }

    public function activeTtsDriver(): string
    {
        return (string) config('voice.tts.default', 'browser');
    }

    public function activeLlmDriver(): string
    {
        return (string) config('voice.llm.default', 'gemini');
    }

    /**
     * Return safe, secret-free provider status for health checks.
     *
     * @return array<string, mixed>
     */
    public function availableProviders(): array
    {
        $llmDrivers = [];
        foreach ((array) config('voice.llm.drivers', []) as $name => $cfg) {
            $configured = $name === 'gemini'
                ? trim((string) ($cfg['api_key'] ?? '')) !== ''
                : trim((string) ($cfg['base_url'] ?? '')) !== '';

            $llmDrivers[$name] = [
                'configured' => $configured,
                'model' => (string) ($cfg['model'] ?? ''),
            ];
        }

        return [
            'stt' => [
                'active' => $this->activeSttDriver(),
                'available' => array_keys((array) config('voice.stt.drivers', [])),
            ],
            'tts' => [
                'active' => $this->activeTtsDriver(),
                'available' => array_keys((array) config('voice.tts.drivers', [])),
            ],
            'llm' => [
                'active' => $this->activeLlmDriver(),
                'drivers' => $llmDrivers,
            ],
        ];
    }
}
