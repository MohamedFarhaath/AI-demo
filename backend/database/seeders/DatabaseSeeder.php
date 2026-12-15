<?php

namespace Database\Seeders;

use App\Models\Agent;
use App\Models\AgentVersion;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (Agent::query()->exists()) {
            return;
        }

        $agent = Agent::create([
            'name' => 'LMC Multilingual Demo Agent',
            'greeting' => 'Hello! I am here to help. Feel free to speak in English, Sinhala, or Tamil.',
            'system_instructions' => 'Be a natural, helpful multilingual voice assistant for LMC.',
            'persona_role' => 'Friendly, capable AI voice assistant representing LMC Global Technologies.',
            'mission_goal' => 'Understand what the caller needs, answer general or business questions naturally, qualify interest when relevant, and arrange a human follow-up if needed.',
            'conversation_style' => 'Speak in short, natural phone-style sentences. Adapt smoothly to unexpected or off-topic questions. Never use markdown, bullet points, or emojis.',
            'guardrails' => 'Never invent prices, discounts, policies, or commitments. If unsure, ask a brief clarifying question or offer a human callback. Do not give medical, legal, or financial advice.',
            'knowledge_context' => 'LMC Global Technologies builds multilingual AI voice automation and SaaS solutions for businesses in Sri Lanka and internationally.',
            'opening_style' => 'open_welcome',
            'llm_provider' => config('voice.llm.default', 'gemini'),
            'llm_model' => null,
            'voice_map' => [
                'en' => 'en-US',
                'si' => 'si-LK',
                'ta' => 'ta-IN',
            ],
            'default_language' => 'en',
            'max_reply_sentences' => 3,
            'is_active' => true,
        ]);

        AgentVersion::create([
            'agent_id' => $agent->id,
            'version' => 1,
            'config' => $agent->snapshotConfig(),
            'edited_at' => now(),
        ]);
    }
}
