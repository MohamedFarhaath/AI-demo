<?php

namespace Tests\Unit;

use App\Models\Agent;
use App\Services\Voice\Exceptions\UnsupportedLanguageException;
use App\Services\Voice\ProviderManager;
use App\Services\Voice\Providers\BrowserSpeechToText;
use App\Services\Voice\Providers\BrowserTextToSpeech;
use App\Services\Voice\Providers\GeminiLLM;
use App\Services\Voice\Providers\OllamaLLM;
use App\Services\Voice\Providers\OpenAiCompatibleTextToSpeech;
use Tests\TestCase;

class ProviderManagerTest extends TestCase
{
    public function test_resolves_configured_providers_and_switches_llm_via_config(): void
    {
        $manager = app(ProviderManager::class);

        $this->assertInstanceOf(BrowserSpeechToText::class, $manager->stt());
        $this->assertInstanceOf(BrowserTextToSpeech::class, $manager->tts());
        $this->assertInstanceOf(OpenAiCompatibleTextToSpeech::class, $manager->tts('openai_compatible'));

        config(['voice.llm.default' => 'gemini']);
        $this->assertInstanceOf(GeminiLLM::class, $manager->llm());

        config(['voice.llm.default' => 'ollama']);
        $this->assertInstanceOf(OllamaLLM::class, $manager->llm());
    }

    public function test_agent_resolves_voice_from_voice_map_with_prefix_fallback(): void
    {
        $agent = new Agent([
            'voice_map' => [
                'en' => 'en-US',
                'si' => 'si-LK',
                'ta' => 'ta-IN',
            ],
        ]);

        $this->assertSame('si-LK', $agent->resolveVoiceForLanguage('si'));
        $this->assertSame('si-LK', $agent->resolveVoiceForLanguage('si-LK'));
        $this->assertSame('ta-IN', $agent->resolveVoiceForLanguage('ta'));
        $this->assertNull($agent->resolveVoiceForLanguage('ja'));
        $this->assertNull($agent->resolveVoiceForLanguage(null));
    }

    public function test_browser_tts_throws_unsupported_language_exception_for_empty_language(): void
    {
        $tts = new BrowserTextToSpeech();

        $this->expectException(UnsupportedLanguageException::class);
        $tts->synthesize('Hello', '');
    }
}
