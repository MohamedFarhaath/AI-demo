import type {
  Agent,
  HealthResponse,
  SessionRecord,
  StartSessionResponse,
  TurnResponse,
} from '../types/voice';

const API_BASE = (import.meta.env.VITE_API_BASE_URL || 'http://localhost:8000').replace(/\/$/, '');

async function request<T>(path: string, init?: RequestInit): Promise<T> {
  let response: Response;
  try {
    response = await fetch(`${API_BASE}/api/v1${path}`, {
      ...init,
      headers: {
        Accept: 'application/json',
        ...(init?.body instanceof FormData ? {} : { 'Content-Type': 'application/json' }),
        ...(init?.headers ?? {}),
      },
    });
  } catch {
    throw new Error(`Cannot reach backend at ${API_BASE}. Make sure Laravel is running (php artisan serve).`);
  }

  const data = await response.json().catch(() => ({}));
  if (!response.ok) {
    const message = (data && typeof data.message === 'string' && data.message) || `HTTP ${response.status}`;
    throw new Error(message);
  }

  return data as T;
}

export const voiceApi = {
  health: () => request<HealthResponse>('/health'),
  listSessions: () => request<{ sessions: SessionRecord[] }>('/sessions'),
  listAgents: () => request<{ agents: Agent[] }>('/agents'),
  getAgent: (id: number) => request<{ agent: Agent; latest_version: number }>(`/agents/${id}`),
  updateAgent: (id: number, payload: Partial<Agent>) =>
    request<{ agent: Agent; version: number }>(`/agents/${id}`, {
      method: 'PATCH',
      body: JSON.stringify(payload),
    }),
  startSession: (agentId: number, initialLanguage?: string) =>
    request<StartSessionResponse>(`/agents/${agentId}/test/start`, {
      method: 'POST',
      body: JSON.stringify({ initial_language: initialLanguage || null }),
    }),
  sendTurn: (
    agentId: number,
    payload: {
      session_id: number;
      transcript_text: string;
      language_hint?: string;
      stt_confidence?: number;
      stt_ms?: number;
    }
  ) =>
    request<TurnResponse>(`/agents/${agentId}/test/turn`, {
      method: 'POST',
      body: JSON.stringify(payload),
    }),
  endSession: (agentId: number, sessionId: number) =>
    request<{ session_id: number; status: string }>(`/agents/${agentId}/test/end`, {
      method: 'POST',
      body: JSON.stringify({ session_id: sessionId }),
    }),
};
