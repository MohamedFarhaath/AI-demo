<?php

namespace App\Services\Voice;

use App\Models\Agent;
use App\Models\SessionMessage;
use App\Models\TestSession;
use App\Models\UsageEvent;
use App\Services\Voice\Exceptions\ProviderException;
use App\Services\Voice\Exceptions\UnsupportedLanguageException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class VoiceTurnService
{
    public function __construct(private readonly ProviderManager $providers)
    {
    }

    /**
     * Execute one conversational turn for a test session.
     *
     * @param  array{
     *     transcript_text?: ?string,
     *     language_hint?: ?string,
     *     stt_confidence?: ?float,
     *     stt_ms?: ?int,
     *     audio?: ?UploadedFile,
     * }  $input
     * @return array<string, mixed>
     */
    public function handleTurn(Agent $agent, TestSession $session, array $input): array
    {
        $warnings = [];
        $sttMs = (int) ($input['stt_ms'] ?? 0);
        $audioSeconds = 0.0;

        $userText = trim((string) ($input['transcript_text'] ?? ''));
        $languageHint = $this->normalizeLanguageCode($input['language_hint'] ?? null);
        $confidence = isset($input['stt_confidence']) ? (float) $input['stt_confidence'] : 1.0;

        // Optional server-side STT path (for future paid/local STT adapters)
        if ($userText === '' && isset($input['audio']) && $input['audio'] instanceof UploadedFile) {
            $sttStart = microtime(true);
            $sttResult = $this->providers->stt()->transcribe($input['audio']->getRealPath());
            $sttMs = (int) round((microtime(true) - $sttStart) * 1000);
            $userText = trim((string) ($sttResult['text'] ?? ''));
            $languageHint = $this->normalizeLanguageCode($sttResult['language'] ?? $languageHint);
            $confidence = (float) ($sttResult['confidence'] ?? 1.0);
        }

        if ($userText === '') {
            return [
                'user_text' => '',
                'detected_language' => $session->current_language ?: $agent->default_language,
                'reply_text' => 'I did not catch anything. Could you please speak again?',
                'reply_audio_url' => null,
                'voice_id' => $agent->resolveVoiceForLanguage($session->current_language ?: $agent->default_language),
                'latency_ms' => ['stt' => $sttMs, 'llm' => 0, 'tts' => 0, 'total' => $sttMs],
                'warnings' => ['Empty or silent input received.'],
            ];
        }

        $minConfidence = (float) config('voice.min_stt_confidence', 0.45);
        $lowConfidence = $confidence > 0 && $confidence < $minConfidence;
        if ($lowConfidence) {
            $warnings[] = 'Low speech recognition confidence; asked user to confirm preferred language.';
        }

        $history = $session->messages()
            ->orderBy('id')
            ->get(['role', 'text'])
            ->map(fn (SessionMessage $m) => [
                'role' => $m->role,
                'content' => $m->text,
            ])
            ->all();

        $history[] = [
            'role' => 'user',
            'content' => $userText,
        ];

        $llmDriver = $agent->llm_provider ?: $this->providers->activeLlmDriver();
        $llmModel = $agent->llm_model ?: (string) config("voice.llm.drivers.{$llmDriver}.model", '');

        $systemPrompt = $this->buildSystemPrompt($agent, $languageHint, $lowConfidence);

        $llmStart = microtime(true);
        $detectedLanguage = $languageHint ?: ($session->current_language ?: $agent->default_language);
        $replyText = '';
        $intentOrTopic = null;
        $needsFollowup = false;
        $escalationSuggested = false;
        $notes = null;

        try {
            $llm = $this->providers->llm($llmDriver, $agent->llm_model);
            $rawOutput = $llm->generate($history, $systemPrompt);
            $parsed = $this->parseStructuredReply($rawOutput, $detectedLanguage);
            $detectedLanguage = $parsed['detected_language'];
            $replyText = $parsed['reply'];
            $intentOrTopic = $parsed['intent_or_topic'];
            $needsFollowup = $parsed['needs_followup'];
            $escalationSuggested = $parsed['escalation_suggested'];
            $notes = $parsed['notes'];
        } catch (ProviderException|Throwable $e) {
            Log::warning('Voice LLM turn failed', [
                'driver' => $llmDriver,
                'error' => $e->getMessage(),
            ]);
            $warnings[] = 'LLM provider failed; returned polite fallback reply.';
            $replyText = 'Sorry, I am having a brief technical issue right now. Could you please repeat that, or would you like a human callback?';
        }
        $llmMs = (int) round((microtime(true) - $llmStart) * 1000);

        $languageSwitched = $this->recordLanguageChangeIfAny($session, $detectedLanguage);

        // TTS resolution / optional server-side synthesis
        $ttsStart = microtime(true);
        $voiceId = $agent->resolveVoiceForLanguage($detectedLanguage);
        $replyAudioUrl = null;
        $ttsDriver = $this->providers->activeTtsDriver();

        if ($ttsDriver !== 'browser') {
            try {
                $ttsResult = $this->providers->tts($ttsDriver)->synthesize($replyText, $detectedLanguage);
                if (! empty($ttsResult['audio'])) {
                    $ext = $this->extensionForMime((string) ($ttsResult['mime'] ?? 'audio/mpeg'));
                    $filename = Str::uuid()->toString().".{$ext}";
                    Storage::disk('local')->put("tts/{$filename}", $ttsResult['audio']);
                    $replyAudioUrl = url("/api/v1/tts-audio/{$filename}");
                }
            } catch (UnsupportedLanguageException|ProviderException|Throwable $e) {
                Log::warning('Voice TTS turn failed; falling back to browser/text', [
                    'driver' => $ttsDriver,
                    'language' => $detectedLanguage,
                    'error' => $e->getMessage(),
                ]);
                $warnings[] = "Server TTS fallback ({$ttsDriver}): {$e->getMessage()}";
            }
        } elseif ($voiceId === null) {
            $warnings[] = "No voice configured for language '{$detectedLanguage}' in agent voice_map; returning text reply only.";
        }
        $ttsMs = (int) round((microtime(true) - $ttsStart) * 1000);
        $totalMs = $sttMs + $llmMs + $ttsMs;

        $latency = [
            'stt' => $sttMs,
            'llm' => $llmMs,
            'tts' => $ttsMs,
            'total' => $totalMs,
        ];

        SessionMessage::create([
            'test_session_id' => $session->id,
            'role' => 'user',
            'text' => $userText,
            'language' => $detectedLanguage,
            'latency' => ['stt' => $sttMs],
            'created_at' => now(),
        ]);

        SessionMessage::create([
            'test_session_id' => $session->id,
            'role' => 'assistant',
            'text' => $replyText,
            'language' => $detectedLanguage,
            'latency' => $latency,
            'created_at' => now(),
        ]);

        UsageEvent::create([
            'tenant_id' => $session->tenant_id,
            'test_session_id' => $session->id,
            'provider' => $llmDriver,
            'model' => $llmModel,
            'audio_seconds' => $audioSeconds,
            'chars' => mb_strlen($userText) + mb_strlen($replyText),
            'ms' => $llmMs,
            'created_at' => now(),
        ]);

        return [
            'user_text' => $userText,
            'detected_language' => $detectedLanguage,
            'language_switched' => $languageSwitched,
            'reply_text' => $replyText,
            'reply_audio_url' => $replyAudioUrl,
            'voice_id' => $voiceId,
            'intent_or_topic' => $intentOrTopic,
            'needs_followup' => $needsFollowup,
            'escalation_suggested' => $escalationSuggested,
            'notes' => $notes,
            'latency_ms' => $latency,
            'warnings' => $warnings,
        ];
    }

    private function buildSystemPrompt(Agent $agent, ?string $languageHint, bool $lowConfidence): string
    {
        $maxSentences = max(1, (int) $agent->max_reply_sentences);
        $hintNote = $languageHint ? "The client speech recognizer's language hint is '{$languageHint}'." : 'No language hint was provided; infer from the text.';
        $confidenceNote = $lowConfidence
            ? 'IMPORTANT: Speech recognition confidence was low. Politely ask the user which language they prefer (e.g., Sinhala, Tamil, or English) and ask them to repeat if needed.'
            : '';

        $sections = array_filter([
            $agent->persona_role ? "Persona: {$agent->persona_role}" : null,
            $agent->mission_goal ? "Goal: {$agent->mission_goal}" : null,
            $agent->conversation_style ? "Conversation Style: {$agent->conversation_style}" : null,
            $agent->guardrails ? "Guardrails: {$agent->guardrails}" : null,
            $agent->knowledge_context ? "Business Knowledge Context:\n{$agent->knowledge_context}" : null,
            $agent->system_instructions ? "Additional Instructions: {$agent->system_instructions}" : null,
        ]);

        $corePrompt = implode("\n\n", $sections);

        return trim(<<<PROMPT
{$corePrompt}

Response rules:
- Think naturally and respond conversationally on your own; do not follow a rigid script.
- Keep your reply to at most {$maxSentences} short, natural spoken sentences (no markdown, bullets, or emojis).
- Detect the language of the user's latest message and reply in that exact language.
- Use natural, standard, properly spelled script (do not invent or garble words).
- {$hintNote}
{$confidenceNote}

You MUST respond ONLY with a valid JSON object matching this exact schema (no markdown, no extra text). Use raw UTF-8 characters directly in JSON strings (never use \uXXXX unicode escapes):
{"detected_language": "<ISO-639-1 code such as en, si, ta>", "reply": "<your spoken response>", "intent_or_topic": "<short 2-5 word topic>", "needs_followup": false, "escalation_suggested": false, "notes": "<optional brief note or null>"}
PROMPT);
    }

    /**
     * @return array{
     *     detected_language: string,
     *     reply: string,
     *     intent_or_topic: ?string,
     *     needs_followup: bool,
     *     escalation_suggested: bool,
     *     notes: ?string
     * }
     */
    private function parseStructuredReply(string $rawOutput, string $fallbackLanguage): array
    {
        $cleaned = trim($rawOutput);
        if (str_starts_with($cleaned, '```')) {
            $cleaned = preg_replace('/^```(?:json)?\s*|\s*```$/s', '', $cleaned) ?? $cleaned;
            $cleaned = trim($cleaned);
        }

        $decoded = json_decode($cleaned, true);
        if (is_array($decoded) && isset($decoded['reply']) && is_string($decoded['reply'])) {
            $lang = $this->normalizeLanguageCode($decoded['detected_language'] ?? null) ?? $fallbackLanguage;

            return [
                'detected_language' => $lang,
                'reply' => trim($decoded['reply']),
                'intent_or_topic' => isset($decoded['intent_or_topic']) && is_string($decoded['intent_or_topic']) ? trim($decoded['intent_or_topic']) : null,
                'needs_followup' => (bool) ($decoded['needs_followup'] ?? false),
                'escalation_suggested' => (bool) ($decoded['escalation_suggested'] ?? false),
                'notes' => isset($decoded['notes']) && is_string($decoded['notes']) ? trim($decoded['notes']) : null,
            ];
        }

        // Resilient fallback if LLM emits invalid JSON (e.g., malformed \uXXX escapes)
        if (preg_match('/"reply"\s*:\s*"((?:[^"\\\\]|\\\\.)*)"/s', $cleaned, $replyMatch)) {
            $lang = $fallbackLanguage;
            if (preg_match('/"detected_language"\s*:\s*"([^"]+)"/i', $cleaned, $langMatch)) {
                $lang = $this->normalizeLanguageCode($langMatch[1]) ?? $fallbackLanguage;
            }

            $reply = stripcslashes(
                preg_replace_callback('/\\\\u([0-9a-fA-F]{4})/', static fn (array $m) => mb_chr((int) hexdec($m[1]), 'UTF-8'), $replyMatch[1]) ?? $replyMatch[1]
            );

            return [
                'detected_language' => $lang,
                'reply' => trim($reply),
                'intent_or_topic' => null,
                'needs_followup' => false,
                'escalation_suggested' => false,
                'notes' => null,
            ];
        }

        return [
            'detected_language' => $fallbackLanguage,
            'reply' => $cleaned,
            'intent_or_topic' => null,
            'needs_followup' => false,
            'escalation_suggested' => false,
            'notes' => null,
        ];
    }

    private function normalizeLanguageCode(?string $code): ?string
    {
        if (! is_string($code) || trim($code) === '') {
            return null;
        }

        $normalized = strtolower(trim($code));
        $base = explode('-', $normalized)[0];

        return preg_replace('/[^a-z]/', '', $base) ?: null;
    }

    private function extensionForMime(string $mime): string
    {
        return match (strtolower(trim($mime))) {
            'audio/wav' => 'wav',
            'audio/opus' => 'opus',
            'audio/aac' => 'aac',
            'audio/flac' => 'flac',
            'audio/pcm' => 'pcm',
            default => 'mp3',
        };
    }

    private function recordLanguageChangeIfAny(TestSession $session, string $newLanguage): bool
    {
        $previous = $session->current_language;
        $metadata = is_array($session->metadata) ? $session->metadata : [];
        $switched = false;

        if ($previous !== null && $previous !== $newLanguage) {
            $switched = true;
            $changes = $metadata['language_changes'] ?? [];
            $changes[] = [
                'from' => $previous,
                'to' => $newLanguage,
                'at' => now()->toIso8601String(),
            ];
            $metadata['language_changes'] = $changes;
        }

        $session->forceFill([
            'initial_language' => $session->initial_language ?? $newLanguage,
            'current_language' => $newLanguage,
            'metadata' => $metadata,
        ])->save();

        return $switched;
    }
}
