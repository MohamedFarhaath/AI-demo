<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateAgentRequest;
use App\Models\Agent;
use App\Models\AgentVersion;
use Illuminate\Http\JsonResponse;

class AgentController extends Controller
{
    public function index(): JsonResponse
    {
        $agents = Agent::query()->orderBy('id')->get();

        return response()->json([
            'agents' => $agents,
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $agent = Agent::findOrFail($id);

        return response()->json([
            'agent' => $agent,
            'latest_version' => $agent->versions()->first()?->version ?? 1,
        ]);
    }

    public function update(UpdateAgentRequest $request, int $id): JsonResponse
    {
        $agent = Agent::findOrFail($id);
        $agent->fill($request->validated());
        $agent->save();

        $nextVersion = ((int) $agent->versions()->max('version')) + 1;

        $version = AgentVersion::create([
            'agent_id' => $agent->id,
            'version' => $nextVersion,
            'config' => $agent->only([
                'name',
                'greeting',
                'system_instructions',
                'llm_provider',
                'llm_model',
                'voice_map',
                'default_language',
                'max_reply_sentences',
                'is_active',
            ]),
            'edited_at' => now(),
        ]);

        return response()->json([
            'agent' => $agent->fresh(),
            'version' => $version->version,
        ]);
    }
}
