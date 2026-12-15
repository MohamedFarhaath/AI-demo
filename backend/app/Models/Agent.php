<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Agent extends Model
{
    protected $fillable = [
        'tenant_id',
        'name',
        'greeting',
        'system_instructions',
        'persona_role',
        'mission_goal',
        'conversation_style',
        'guardrails',
        'knowledge_context',
        'opening_style',
        'llm_provider',
        'llm_model',
        'voice_map',
        'default_language',
        'max_reply_sentences',
        'is_active',
    ];

    protected $casts = [
        'voice_map' => 'array',
        'max_reply_sentences' => 'integer',
        'is_active' => 'boolean',
    ];

    public function versions(): HasMany
    {
        return $this->hasMany(AgentVersion::class)->orderByDesc('version');
    }

    public function testSessions(): HasMany
    {
        return $this->hasMany(TestSession::class);
    }

    /**
     * Resolve the configured voice identifier for a given language code.
     * Supports exact match (e.g. "si-LK") or base language prefix (e.g. "si").
     */
    public function resolveVoiceForLanguage(?string $language): ?string
    {
        if (! $language || ! is_array($this->voice_map)) {
            return null;
        }

        $normalized = strtolower(trim($language));
        $base = explode('-', $normalized)[0];

        foreach ($this->voice_map as $key => $voice) {
            $k = strtolower(trim((string) $key));
            if ($k === $normalized || $k === $base) {
                return $voice !== '' ? (string) $voice : null;
            }
        }

        return null;
    }

    /**
     * Snapshot the agent's configurable fields for agent_versions.
     *
     * @return array<string, mixed>
     */
    public function snapshotConfig(): array
    {
        return $this->only([
            'name',
            'greeting',
            'system_instructions',
            'persona_role',
            'mission_goal',
            'conversation_style',
            'guardrails',
            'knowledge_context',
            'opening_style',
            'llm_provider',
            'llm_model',
            'voice_map',
            'default_language',
            'max_reply_sentences',
            'is_active',
        ]);
    }
}
