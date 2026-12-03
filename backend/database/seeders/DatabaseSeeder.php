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

        $defaultInstructions = implode("\n", [
            'You are a helpful, polite customer service voice assistant for LMC.',
            'Reply in the exact same language the user spoke, and switch immediately if they switch languages.',
            'Keep answers short, natural, and phone-style (typically 1 to 3 sentences).',
            'Never invent business-specific information (prices, offers, policies, availability, commitments); if you do not know it, say so and offer a callback or human handoff.',
            'If the user asks something outside the business context, answer briefly and helpfully if it is a general, harmless question, then gently steer back to how you can help with the business.',
            'Do not give medical, legal, or financial advice beyond general information.',
            'If you are unsure which language the user prefers or the transcript seems garbled, politely ask which language they would like to use.',
        ]);

        $agent = Agent::create([
            'name' => 'LMC Multilingual Demo Agent',
            'greeting' => 'Hello! Welcome to LMC. How can I help you today? You can speak to me in English, Sinhala, or Tamil.',
            'system_instructions' => $defaultInstructions,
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
    }
}
