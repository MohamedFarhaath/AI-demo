<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\TestSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class VoiceApiTest extends TestCase
{
    use RefreshDatabase;

    private function createAgent(array $overrides = []): Agent
    {
        return Agent::create(array_merge([
            'name' => 'Test Voice Agent',
            'greeting' => 'Hello! How can I help?',
            'system_instructions' => 'Be helpful and concise.',
            'llm_provider' => 'gemini',
            'llm_model' => 'gemini-2.5-flash',
            'voice_map' => ['en' => 'en-US', 'si' => 'si-LK', 'ta' => 'ta-IN'],
            'default_language' => 'en',
            'max_reply_sentences' => 3,
            'is_active' => true,
        ], $overrides));
    }

    public function test_health_endpoint_does_not_leak_api_keys(): void
    {
        config(['voice.llm.drivers.gemini.api_key' => 'SUPER_SECRET_GEMINI_KEY_12345']);

        $response = $this->getJson('/api/v1/health');

        $response->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('providers.llm.drivers.gemini.configured', true);

        $this->assertStringNotContainsString('SUPER_SECRET_GEMINI_KEY_12345', $response->getContent());
    }

    public function test_updating_agent_creates_new_agent_version(): void
    {
        $agent = $this->createAgent();

        $response = $this->patchJson("/api/v1/agents/{$agent->id}", [
            'greeting' => 'Ayubowan! Welcome to LMC.',
            'max_reply_sentences' => 2,
        ]);

        $response->assertOk()
            ->assertJsonPath('version', 1)
            ->assertJsonPath('agent.greeting', 'Ayubowan! Welcome to LMC.');

        $this->assertDatabaseHas('agent_versions', [
            'agent_id' => $agent->id,
            'version' => 1,
        ]);
    }

    public function test_voice_session_turn_logs_language_switch_and_handles_unsupported_voice_gracefully(): void
    {
        config(['voice.llm.drivers.gemini.api_key' => 'test-key']);
        $agent = $this->createAgent();

        $start = $this->postJson("/api/v1/agents/{$agent->id}/test/start", [
            'initial_language' => 'en',
        ])->assertCreated();

        $sessionId = $start->json('session_id');

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::sequence()
                ->push([
                    'candidates' => [[
                        'content' => ['parts' => [['text' => '{"detected_language":"si","reply":"ආයුබෝවන්! ඔබට කෙසේ උදව් කළ හැකිද?"}']]],
                    ]],
                ], 200)
                ->push([
                    'candidates' => [[
                        'content' => ['parts' => [['text' => '{"detected_language":"fr","reply":"Bonjour! Comment puis-je vous aider?"}']]],
                    ]],
                ], 200),
        ]);

        // Turn 1: switches en -> si
        $turn1 = $this->postJson("/api/v1/agents/{$agent->id}/test/turn", [
            'session_id' => $sessionId,
            'transcript_text' => 'ආයුබෝවන්',
            'language_hint' => 'si',
            'stt_confidence' => 0.92,
            'stt_ms' => 120,
        ]);

        $turn1->assertOk()
            ->assertJsonPath('detected_language', 'si')
            ->assertJsonPath('language_switched', true)
            ->assertJsonPath('voice_id', 'si-LK')
            ->assertJsonCount(0, 'warnings');

        // Turn 2: switches si -> fr (not in voice_map, must not crash)
        $turn2 = $this->postJson("/api/v1/agents/{$agent->id}/test/turn", [
            'session_id' => $sessionId,
            'transcript_text' => 'Bonjour',
            'language_hint' => 'fr',
            'stt_confidence' => 0.9,
            'stt_ms' => 110,
        ]);

        $turn2->assertOk()
            ->assertJsonPath('detected_language', 'fr')
            ->assertJsonPath('voice_id', null);

        $this->assertNotEmpty($turn2->json('warnings'));

        $session = TestSession::findOrFail($sessionId);
        $this->assertCount(2, $session->metadata['language_changes'] ?? []);

        $this->assertDatabaseCount('usage_events', 2);

        $this->postJson("/api/v1/agents/{$agent->id}/test/end", [
            'session_id' => $sessionId,
        ])->assertOk()
            ->assertJsonPath('status', 'ended');
    }

    public function test_llm_failure_returns_polite_fallback_reply_without_crashing(): void
    {
        config(['voice.llm.drivers.gemini.api_key' => 'test-key']);
        $agent = $this->createAgent();

        $sessionId = $this->postJson("/api/v1/agents/{$agent->id}/test/start")
            ->json('session_id');

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response(['error' => 'upstream error'], 500),
        ]);

        $response = $this->postJson("/api/v1/agents/{$agent->id}/test/turn", [
            'session_id' => $sessionId,
            'transcript_text' => 'What are your prices?',
            'language_hint' => 'en',
        ]);

        $response->assertOk();
        $this->assertNotEmpty($response->json('reply_text'));
        $this->assertNotEmpty($response->json('warnings'));
    }

    public function test_adaptive_opening_style_does_not_force_scripted_greeting_and_sessions_list_works(): void
    {
        $agent = $this->createAgent([
            'opening_style' => 'adaptive',
            'greeting' => 'Should not be forced',
        ]);

        $start = $this->postJson("/api/v1/agents/{$agent->id}/test/start")
            ->assertCreated()
            ->assertJsonPath('opening_style', 'adaptive')
            ->assertJsonPath('greeting', '');

        $this->assertDatabaseCount('session_messages', 0);

        $this->getJson('/api/v1/sessions')
            ->assertOk()
            ->assertJsonCount(1, 'sessions')
            ->assertJsonPath('sessions.0.id', $start->json('session_id'));
    }

    public function test_openai_compatible_tts_synthesizes_audio_and_falls_back_cleanly_on_missing_voice(): void
    {
        config([
            'voice.llm.drivers.gemini.api_key' => 'test-key',
            'voice.tts.default' => 'openai_compatible',
            'voice.tts.drivers.openai_compatible.base_url' => 'https://tts.example.test',
            'voice.tts.drivers.openai_compatible.api_key' => 'tts-key',
            'voice.tts.drivers.openai_compatible.voices' => [
                'en' => 'alloy',
                'ta' => '',
                'si' => '',
                'default' => '',
            ],
        ]);

        $agent = $this->createAgent();
        $sessionId = $this->postJson("/api/v1/agents/{$agent->id}/test/start")
            ->json('session_id');

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::sequence()
                ->push([
                    'candidates' => [[
                        'content' => ['parts' => [['text' => '{"detected_language":"en","reply":"Hello from server TTS!"}']]],
                    ]],
                ], 200)
                ->push([
                    'candidates' => [[
                        'content' => ['parts' => [['text' => '{"detected_language":"ta","reply":"வணக்கம்!"}']]],
                    ]],
                ], 200),
            'tts.example.test/v1/audio/speech' => Http::response('FAKE_MP3_BYTES', 200, ['Content-Type' => 'audio/mpeg']),
        ]);

        // Turn 1: English has a configured voice -> returns reply_audio_url
        $turn1 = $this->postJson("/api/v1/agents/{$agent->id}/test/turn", [
            'session_id' => $sessionId,
            'transcript_text' => 'Hello',
            'language_hint' => 'en',
        ])->assertOk()
            ->assertJsonPath('detected_language', 'en');

        $this->assertNotEmpty($turn1->json('reply_audio_url'));

        // Turn 2: Tamil has no configured voice -> falls back cleanly with warning, no crash
        $turn2 = $this->postJson("/api/v1/agents/{$agent->id}/test/turn", [
            'session_id' => $sessionId,
            'transcript_text' => 'வணக்கம்',
            'language_hint' => 'ta',
        ])->assertOk()
            ->assertJsonPath('detected_language', 'ta')
            ->assertJsonPath('language_switched', true)
            ->assertJsonPath('reply_audio_url', null);

        $this->assertNotEmpty($turn2->json('warnings'));
    }
}
