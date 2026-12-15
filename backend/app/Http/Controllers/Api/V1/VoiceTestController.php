<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\EndTestSessionRequest;
use App\Http\Requests\Api\V1\StartTestSessionRequest;
use App\Http\Requests\Api\V1\TurnRequest;
use App\Models\Agent;
use App\Models\SessionMessage;
use App\Models\TestSession;
use App\Services\Voice\VoiceTurnService;
use Illuminate\Http\JsonResponse;

class VoiceTestController extends Controller
{
    public function start(StartTestSessionRequest $request, int $id): JsonResponse
    {
        $agent = Agent::findOrFail($id);
        $initialLanguage = $request->validated('initial_language') ?: $agent->default_language;

        $session = TestSession::create([
            'tenant_id' => $agent->tenant_id,
            'agent_id' => $agent->id,
            'status' => 'active',
            'initial_language' => $initialLanguage,
            'current_language' => $initialLanguage,
            'metadata' => ['language_changes' => []],
            'started_at' => now(),
        ]);

        if (($agent->opening_style ?? 'open_welcome') === 'open_welcome' && trim((string) $agent->greeting) !== '') {
            SessionMessage::create([
                'test_session_id' => $session->id,
                'role' => 'assistant',
                'text' => $agent->greeting,
                'language' => $agent->default_language,
                'latency' => ['stt' => 0, 'llm' => 0, 'tts' => 0, 'total' => 0],
                'created_at' => now(),
            ]);
        }

        return response()->json([
            'session_id' => $session->id,
            'agent_id' => $agent->id,
            'opening_style' => $agent->opening_style ?? 'open_welcome',
            'greeting' => ($agent->opening_style ?? 'open_welcome') === 'open_welcome' ? $agent->greeting : '',
            'default_language' => $agent->default_language,
            'voice_id' => $agent->resolveVoiceForLanguage($agent->default_language),
            'voice_map' => $agent->voice_map ?? [],
        ], 201);
    }

    public function sessions(): JsonResponse
    {
        $sessions = TestSession::query()
            ->with('agent:id,name')
            ->withCount('messages')
            ->orderByDesc('id')
            ->limit(25)
            ->get();

        return response()->json([
            'sessions' => $sessions,
        ]);
    }

    public function ttsAudio(string $filename)
    {
        if (! preg_match('/^[a-zA-Z0-9\-]+\.(mp3|wav|opus|aac|flac|pcm)$/', $filename)) {
            abort(404);
        }

        $path = storage_path("app/private/tts/{$filename}");
        if (! is_file($path)) {
            $path = storage_path("app/tts/{$filename}");
        }
        if (! is_file($path)) {
            abort(404);
        }

        return response()->file($path);
    }

    public function turn(TurnRequest $request, int $id, VoiceTurnService $voiceTurn): JsonResponse
    {
        $agent = Agent::findOrFail($id);
        $session = TestSession::where('agent_id', $agent->id)
            ->findOrFail((int) $request->validated('session_id'));

        if ($session->status !== 'active') {
            return response()->json([
                'message' => 'This test session has already ended.',
            ], 422);
        }

        $result = $voiceTurn->handleTurn($agent, $session, [
            'transcript_text' => $request->validated('transcript_text'),
            'language_hint' => $request->validated('language_hint'),
            'stt_confidence' => $request->validated('stt_confidence'),
            'stt_ms' => $request->validated('stt_ms'),
            'audio' => $request->file('audio'),
        ]);

        return response()->json($result);
    }

    public function end(EndTestSessionRequest $request, int $id): JsonResponse
    {
        $agent = Agent::findOrFail($id);
        $session = TestSession::where('agent_id', $agent->id)
            ->findOrFail((int) $request->validated('session_id'));

        $session->forceFill([
            'status' => 'ended',
            'ended_at' => now(),
        ])->save();

        $messages = $session->messages()->get(['id', 'role', 'text', 'language', 'latency', 'created_at']);

        return response()->json([
            'session_id' => $session->id,
            'status' => $session->status,
            'started_at' => $session->started_at?->toIso8601String(),
            'ended_at' => $session->ended_at?->toIso8601String(),
            'metadata' => $session->metadata ?? [],
            'messages' => $messages,
        ]);
    }
}
