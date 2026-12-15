export interface Agent {
  id: number;
  name: string;
  greeting: string;
  system_instructions: string;
  persona_role: string | null;
  mission_goal: string | null;
  conversation_style: string | null;
  guardrails: string | null;
  knowledge_context: string | null;
  opening_style: 'open_welcome' | 'adaptive';
  llm_provider: string;
  llm_model: string | null;
  voice_map: Record<string, string> | null;
  default_language: string;
  max_reply_sentences: number;
  is_active: boolean;
}

export interface HealthResponse {
  status: string;
  providers: {
    stt: { active: string; available: string[] };
    tts: { active: string; available: string[] };
    llm: {
      active: string;
      drivers: Record<string, { configured: boolean; model: string }>;
    };
  };
}

export interface StartSessionResponse {
  session_id: number;
  agent_id: number;
  opening_style: 'open_welcome' | 'adaptive';
  greeting: string;
  default_language: string;
  voice_id: string | null;
  voice_map: Record<string, string>;
}

export interface LatencyBreakdown {
  stt: number;
  llm: number;
  tts: number;
  total: number;
}

export interface TurnResponse {
  user_text: string;
  detected_language: string;
  language_switched: boolean;
  reply_text: string;
  reply_audio_url: string | null;
  voice_id: string | null;
  intent_or_topic: string | null;
  needs_followup: boolean;
  escalation_suggested: boolean;
  notes: string | null;
  latency_ms: LatencyBreakdown;
  warnings: string[];
}

export interface TranscriptEntry {
  id: string;
  role: 'user' | 'assistant';
  text: string;
  language: string;
  timestamp: string;
  intent_or_topic?: string | null;
  needs_followup?: boolean;
  escalation_suggested?: boolean;
  latency?: LatencyBreakdown;
  warnings?: string[];
}

export interface SessionRecord {
  id: number;
  agent_id: number;
  status: string;
  initial_language: string | null;
  current_language: string | null;
  messages_count: number;
  started_at: string | null;
  ended_at: string | null;
  metadata?: {
    language_changes?: Array<{ from: string; to: string; at: string }>;
  } | null;
  agent?: { id: number; name: string };
}

export const LANGUAGE_OPTIONS = [
  { code: 'auto', label: 'Auto-detect (last confirmed)', bcp47: '' },
  { code: 'si', label: 'Sinhala (si-LK)', bcp47: 'si-LK' },
  { code: 'ta', label: 'Tamil (ta-IN)', bcp47: 'ta-IN' },
  { code: 'en', label: 'English (en-US)', bcp47: 'en-US' },
  { code: 'other', label: 'Other (custom BCP-47)', bcp47: '' },
] as const;

export function toBcp47(langCode: string): string {
  const normalized = langCode.trim().toLowerCase();
  if (!normalized) return 'en-US';
  if (normalized.includes('-')) return langCode;
  const map: Record<string, string> = {
    si: 'si-LK',
    ta: 'ta-IN',
    en: 'en-US',
    hi: 'hi-IN',
    fr: 'fr-FR',
    de: 'de-DE',
    es: 'es-ES',
    ja: 'ja-JP',
    zh: 'zh-CN',
  };
  return map[normalized] ?? normalized;
}
