import { useEffect, useMemo, useState } from 'react';
import './App.css';
import { useBrowserSpeech } from './hooks/useBrowserSpeech';
import { voiceApi } from './services/api';
import {
  LANGUAGE_OPTIONS,
  toBcp47,
  type Agent,
  type HealthResponse,
  type SessionRecord,
  type TranscriptEntry,
} from './types/voice';

type NavTab = 'agents' | 'dashboard' | 'calls';
type AgentSubTab = 'session' | 'settings' | 'voices';

function nowTime(): string {
  return new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' });
}

export function App() {
  const {
    isSttSupported,
    isTtsSupported,
    voices,
    isListening,
    isSpeaking,
    startListening,
    stopListening,
    speak,
    playReplyAudio,
    stopSpeaking,
  } = useBrowserSpeech();

  const [activeTab, setActiveTab] = useState<NavTab>('agents');
  const [agentSubTab, setAgentSubTab] = useState<AgentSubTab>('session');
  const [health, setHealth] = useState<HealthResponse | null>(null);
  const [agent, setAgent] = useState<Agent | null>(null);
  const [agentVersion, setAgentVersion] = useState<number>(1);
  const [sessions, setSessions] = useState<SessionRecord[]>([]);
  const [sessionId, setSessionId] = useState<number | null>(null);
  const [selectedLang, setSelectedLang] = useState<string>('auto');
  const [customLang, setCustomLang] = useState<string>('fr-FR');
  const [lastConfirmedLang, setLastConfirmedLang] = useState<string>('en');
  const [transcript, setTranscript] = useState<TranscriptEntry[]>([]);
  const [manualText, setManualText] = useState<string>('');
  const [isProcessing, setIsProcessing] = useState<boolean>(false);
  const [errorBanner, setErrorBanner] = useState<string | null>(null);
  const [statusNote, setStatusNote] = useState<string | null>(null);

  // Goal-driven Agent settings form state
  const [personaRoleDraft, setPersonaRoleDraft] = useState<string>('');
  const [missionGoalDraft, setMissionGoalDraft] = useState<string>('');
  const [conversationStyleDraft, setConversationStyleDraft] = useState<string>('');
  const [guardrailsDraft, setGuardrailsDraft] = useState<string>('');
  const [knowledgeContextDraft, setKnowledgeContextDraft] = useState<string>('');
  const [openingStyleDraft, setOpeningStyleDraft] = useState<'open_welcome' | 'adaptive'>('open_welcome');
  const [greetingDraft, setGreetingDraft] = useState<string>('');
  const [llmProviderDraft, setLlmProviderDraft] = useState<string>('gemini');
  const [maxSentencesDraft, setMaxSentencesDraft] = useState<number>(3);
  const [isSavingAgent, setIsSavingAgent] = useState<boolean>(false);

  const loadInitialData = async () => {
    setErrorBanner(null);
    try {
      const [h, list, sess] = await Promise.all([
        voiceApi.health(),
        voiceApi.listAgents(),
        voiceApi.listSessions().catch(() => ({ sessions: [] })),
      ]);
      setHealth(h);
      setSessions(sess.sessions);

      const firstAgent = list.agents[0];
      if (firstAgent) {
        const detail = await voiceApi.getAgent(firstAgent.id);
        const a = detail.agent;
        setAgent(a);
        setAgentVersion(detail.latest_version);
        setPersonaRoleDraft(a.persona_role ?? '');
        setMissionGoalDraft(a.mission_goal ?? '');
        setConversationStyleDraft(a.conversation_style ?? '');
        setGuardrailsDraft(a.guardrails ?? '');
        setKnowledgeContextDraft(a.knowledge_context ?? '');
        setOpeningStyleDraft(a.opening_style ?? 'open_welcome');
        setGreetingDraft(a.greeting ?? '');
        setLlmProviderDraft(a.llm_provider);
        setMaxSentencesDraft(a.max_reply_sentences);
        setLastConfirmedLang(a.default_language || 'en');
      } else {
        setErrorBanner('No agents found in database. Run php artisan db:seed in /backend.');
      }
    } catch (err) {
      setErrorBanner(err instanceof Error ? err.message : 'Failed to connect to backend.');
    }
  };

  useEffect(() => {
    void loadInitialData();
  }, []);

  const refreshSessions = async () => {
    try {
      const res = await voiceApi.listSessions();
      setSessions(res.sessions);
    } catch {
      // ignore background refresh errors
    }
  };

  const recognitionLanguage = useMemo(() => {
    if (selectedLang === 'auto') return toBcp47(lastConfirmedLang);
    if (selectedLang === 'other') return customLang.trim() || 'en-US';
    return toBcp47(selectedLang);
  }, [selectedLang, lastConfirmedLang, customLang]);

  const handleStartSession = async () => {
    if (!agent) return;
    setErrorBanner(null);
    setStatusNote(null);
    try {
      const initialHint = selectedLang === 'auto' ? agent.default_language : selectedLang;
      const res = await voiceApi.startSession(agent.id, initialHint);
      setSessionId(res.session_id);
      setLastConfirmedLang(res.default_language || 'en');

      if (res.opening_style === 'open_welcome' && res.greeting.trim() !== '') {
        const ttsRes = speak(res.greeting, res.voice_id || res.default_language);
        const warnings = ttsRes.warning ? [ttsRes.warning] : [];
        setTranscript([
          {
            id: `greet-${Date.now()}`,
            role: 'assistant',
            text: res.greeting,
            language: res.default_language,
            timestamp: nowTime(),
            warnings,
          },
        ]);
      } else {
        setTranscript([]);
      }
      void refreshSessions();
    } catch (err) {
      setErrorBanner(err instanceof Error ? err.message : 'Could not start session.');
    }
  };

  const handleStopSession = async () => {
    if (!agent || !sessionId) return;
    stopListening();
    stopSpeaking();
    try {
      await voiceApi.endSession(agent.id, sessionId);
      setSessionId(null);
      setStatusNote('Session ended and saved.');
      void refreshSessions();
    } catch (err) {
      setErrorBanner(err instanceof Error ? err.message : 'Could not end session.');
    }
  };

  const submitTurn = async (text: string, confidence = 1.0, sttMs = 0) => {
    if (!agent || !sessionId) return;
    const trimmed = text.trim();
    if (!trimmed) {
      setErrorBanner('Empty or silent input. Please speak again.');
      return;
    }

    setErrorBanner(null);
    setIsProcessing(true);

    const hint = selectedLang === 'auto' ? lastConfirmedLang : selectedLang === 'other' ? customLang : selectedLang;

    try {
      const res = await voiceApi.sendTurn(agent.id, {
        session_id: sessionId,
        transcript_text: trimmed,
        language_hint: hint,
        stt_confidence: confidence,
        stt_ms: sttMs,
      });

      setLastConfirmedLang(res.detected_language);

      const ttsResult = playReplyAudio(res.reply_text, res.voice_id || res.detected_language, res.reply_audio_url);
      const combinedWarnings = [...(res.warnings || [])];
      if (ttsResult.warning) {
        combinedWarnings.push(ttsResult.warning);
      }

      const stamp = nowTime();
      setTranscript((prev) => [
        ...prev,
        {
          id: `u-${Date.now()}`,
          role: 'user',
          text: res.user_text,
          language: res.detected_language,
          timestamp: stamp,
        },
        {
          id: `a-${Date.now() + 1}`,
          role: 'assistant',
          text: res.reply_text,
          language: res.detected_language,
          timestamp: stamp,
          intent_or_topic: res.intent_or_topic,
          needs_followup: res.needs_followup,
          escalation_suggested: res.escalation_suggested,
          latency: res.latency_ms,
          warnings: combinedWarnings,
        },
      ]);
    } catch (err) {
      setErrorBanner(err instanceof Error ? err.message : 'Turn failed.');
    } finally {
      setIsProcessing(false);
    }
  };

  const handlePushToTalkToggle = () => {
    if (!sessionId) return;
    if (isListening) {
      stopListening();
      return;
    }

    setErrorBanner(null);
    startListening(
      recognitionLanguage,
      ({ transcript: spokenText, confidence, sttMs }) => {
        void submitTurn(spokenText, confidence, sttMs);
      },
      (msg) => setErrorBanner(msg)
    );
  };

  const handleManualSend = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!manualText.trim()) return;
    const text = manualText;
    setManualText('');
    await submitTurn(text, 1.0, 0);
  };

  const handleSaveAgent = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!agent) return;
    setIsSavingAgent(true);
    setErrorBanner(null);
    setStatusNote(null);
    try {
      const res = await voiceApi.updateAgent(agent.id, {
        persona_role: personaRoleDraft,
        mission_goal: missionGoalDraft,
        conversation_style: conversationStyleDraft,
        guardrails: guardrailsDraft,
        knowledge_context: knowledgeContextDraft,
        opening_style: openingStyleDraft,
        greeting: greetingDraft,
        llm_provider: llmProviderDraft,
        max_reply_sentences: maxSentencesDraft,
      });
      setAgent(res.agent);
      setAgentVersion(res.version);
      setStatusNote(`Saved agent settings (version ${res.version}).`);
    } catch (err) {
      setErrorBanner(err instanceof Error ? err.message : 'Failed to save agent settings.');
    } finally {
      setIsSavingAgent(false);
    }
  };

  return (
    <div className="platform-layout">
      <aside className="platform-sidebar">
        <div className="brand">
          <span className="brand-eyebrow">Platform</span>
          <h1>LMC AI Voice</h1>
        </div>
        <nav className="nav-menu">
          <button
            className={`nav-item ${activeTab === 'dashboard' ? 'active' : ''}`}
            onClick={() => setActiveTab('dashboard')}
          >
            Dashboard
          </button>
          <button
            className={`nav-item ${activeTab === 'calls' ? 'active' : ''}`}
            onClick={() => {
              setActiveTab('calls');
              void refreshSessions();
            }}
          >
            Calls Record
          </button>
          <button
            className={`nav-item ${activeTab === 'agents' ? 'active' : ''}`}
            onClick={() => setActiveTab('agents')}
          >
            Agents / Session
          </button>
        </nav>

        <div className="sidebar-footer">
          <span className={`badge ${health ? 'ok' : 'warn'}`}>
            Backend: {health ? `OK (${health.providers.llm.active})` : 'Offline'}
          </span>
          <span className={`badge ${isSttSupported ? 'ok' : 'warn'}`}>
            STT: {isSttSupported ? 'Web Speech Ready' : 'Unsupported'}
          </span>
          <span className={`badge ${isTtsSupported ? 'ok' : 'warn'}`}>
            TTS: {isTtsSupported ? `${voices.length} voices` : 'Unsupported'}
          </span>
        </div>
      </aside>

      <div className="main-area">
        {errorBanner && (
          <div className="alert error" role="alert">
            <span><strong>Error:</strong> {errorBanner}</span>
            <button className="link-btn" onClick={() => setErrorBanner(null)}>Dismiss</button>
          </div>
        )}

        {statusNote && <div className="alert info">{statusNote}</div>}

        {activeTab === 'dashboard' && (
          <section className="dashboard-grid">
            <div className="card stat-card">
              <span className="stat-label">Active Agent</span>
              <strong>{agent ? agent.name : 'None'}</strong>
            </div>
            <div className="card stat-card">
              <span className="stat-label">LLM Provider</span>
              <strong>{health?.providers.llm.active ?? 'Unknown'}</strong>
            </div>
            <div className="card stat-card">
              <span className="stat-label">Recorded Sessions</span>
              <strong>{sessions.length}</strong>
            </div>
            <div className="card stat-card">
              <span className="stat-label">Device TTS Voices</span>
              <strong>{voices.length}</strong>
            </div>
          </section>
        )}

        {activeTab === 'calls' && (
          <section className="card">
            <div className="card-header">
              <h2>Calls Record</h2>
              <button className="btn secondary" onClick={() => void refreshSessions()}>Refresh</button>
            </div>
            {sessions.length === 0 ? (
              <p className="note">No sessions recorded yet.</p>
            ) : (
              <div className="table-wrap">
                <table className="calls-table">
                  <thead>
                    <tr>
                      <th>ID</th>
                      <th>Agent</th>
                      <th>Status</th>
                      <th>Initial Lang</th>
                      <th>Current Lang</th>
                      <th>Messages</th>
                      <th>Switches</th>
                    </tr>
                  </thead>
                  <tbody>
                    {sessions.map((s) => (
                      <tr key={s.id}>
                        <td>#{s.id}</td>
                        <td>{s.agent?.name ?? `Agent ${s.agent_id}`}</td>
                        <td><span className="lang-badge">{s.status}</span></td>
                        <td>{s.initial_language ?? '-'}</td>
                        <td>{s.current_language ?? '-'}</td>
                        <td>{s.messages_count}</td>
                        <td>{s.metadata?.language_changes?.length ?? 0}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </section>
        )}

        {activeTab === 'agents' && (
          <div className="agents-workspace">
            <div className="subtabs">
              <button
                className={`subtab ${agentSubTab === 'session' ? 'active' : ''}`}
                onClick={() => setAgentSubTab('session')}
              >
                Live Voice Session
              </button>
              <button
                className={`subtab ${agentSubTab === 'settings' ? 'active' : ''}`}
                onClick={() => setAgentSubTab('settings')}
              >
                Agent Settings (v{agentVersion})
              </button>
              <button
                className={`subtab ${agentSubTab === 'voices' ? 'active' : ''}`}
                onClick={() => setAgentSubTab('voices')}
              >
                Device TTS Voices ({voices.length})
              </button>
            </div>

            {agentSubTab === 'session' && (
              <section className="card voice-panel">
                <div className="card-header">
                  <h2>Voice Session {sessionId ? `#${sessionId}` : ''}</h2>
                  <div className="session-actions">
                    {!sessionId ? (
                      <button className="btn primary" disabled={!agent} onClick={handleStartSession}>
                        Start Session
                      </button>
                    ) : (
                      <button className="btn danger" onClick={handleStopSession}>
                        Stop Session
                      </button>
                    )}
                  </div>
                </div>

                <div className="controls-row">
                  <label className="field">
                    <span>Language</span>
                    <select value={selectedLang} onChange={(e) => setSelectedLang(e.target.value)}>
                      {LANGUAGE_OPTIONS.map((opt) => (
                        <option key={opt.code} value={opt.code}>
                          {opt.label}
                        </option>
                      ))}
                    </select>
                  </label>

                  {selectedLang === 'other' && (
                    <label className="field">
                      <span>BCP-47 Tag</span>
                      <input
                        type="text"
                        value={customLang}
                        onChange={(e) => setCustomLang(e.target.value)}
                        placeholder="e.g. hi-IN, fr-FR"
                      />
                    </label>
                  )}

                  <div className="field">
                    <span>Active Recognition Lang</span>
                    <div className="pill">{recognitionLanguage}</div>
                  </div>
                </div>

                <div className="ptt-bar">
                  <button
                    className={`btn ptt ${isListening ? 'listening' : ''}`}
                    disabled={!sessionId || isProcessing || !isSttSupported}
                    onClick={handlePushToTalkToggle}
                  >
                    {isListening ? 'Listening... Click to Stop' : isProcessing ? 'Thinking...' : 'Push to Talk (Click to Speak)'}
                  </button>
                  {isSpeaking && (
                    <button className="btn secondary" onClick={stopSpeaking}>
                      Stop Audio
                    </button>
                  )}
                </div>

                <form className="manual-form" onSubmit={handleManualSend}>
                  <input
                    type="text"
                    value={manualText}
                    onChange={(e) => setManualText(e.target.value)}
                    disabled={!sessionId || isProcessing}
                    placeholder="Or type a message to test Sinhala / Tamil / English..."
                  />
                  <button className="btn secondary" type="submit" disabled={!sessionId || isProcessing || !manualText.trim()}>
                    Send
                  </button>
                </form>

                <p className="note">
                  Note: Browser speech transcripts may be imperfect, especially for Sinhala/Tamil. Web Speech requires Chrome/Edge and internet.
                </p>

                <div className="transcript">
                  {transcript.length === 0 ? (
                    <div className="empty-state">
                      {sessionId ? 'Session active. Speak or type to start the conversation.' : 'Click Start Session to begin talking with the agent.'}
                    </div>
                  ) : (
                    transcript.map((entry) => (
                      <div key={entry.id} className={`msg ${entry.role}`}>
                        <div className="msg-meta">
                          <strong>{entry.role === 'user' ? 'You' : 'Agent'}</strong>
                          <span className="lang-badge">{entry.language}</span>
                          {entry.intent_or_topic && <span className="topic-badge">{entry.intent_or_topic}</span>}
                          {entry.needs_followup && <span className="flag-badge">Follow-up</span>}
                          {entry.escalation_suggested && <span className="flag-badge warn">Escalate</span>}
                          <span className="time">{entry.timestamp}</span>
                        </div>
                        <p className="msg-text">{entry.text}</p>
                        {entry.latency && (
                          <div className="latency">
                            STT: {entry.latency.stt}ms | LLM: {entry.latency.llm}ms | TTS: {entry.latency.tts}ms | Total: {entry.latency.total}ms
                          </div>
                        )}
                        {entry.warnings && entry.warnings.length > 0 && (
                          <div className="warnings">
                            {entry.warnings.map((w, idx) => (
                              <div key={idx}>Warning: {w}</div>
                            ))}
                          </div>
                        )}
                      </div>
                    ))
                  )}
                </div>
              </section>
            )}

            {agentSubTab === 'settings' && (
              <section className="card">
                <div className="card-header">
                  <h2>Agent Settings (v{agentVersion})</h2>
                </div>
                <form className="settings-form" onSubmit={handleSaveAgent}>
                  <label className="field">
                    <span>Persona Role</span>
                    <input
                      type="text"
                      value={personaRoleDraft}
                      onChange={(e) => setPersonaRoleDraft(e.target.value)}
                    />
                  </label>

                  <div className="settings-grid">
                    <label className="field">
                      <span>Mission / Goal</span>
                      <textarea
                        rows={3}
                        value={missionGoalDraft}
                        onChange={(e) => setMissionGoalDraft(e.target.value)}
                      />
                    </label>

                    <label className="field">
                      <span>Conversation Style</span>
                      <textarea
                        rows={3}
                        value={conversationStyleDraft}
                        onChange={(e) => setConversationStyleDraft(e.target.value)}
                      />
                    </label>

                    <label className="field">
                      <span>Guardrails</span>
                      <textarea
                        rows={3}
                        value={guardrailsDraft}
                        onChange={(e) => setGuardrailsDraft(e.target.value)}
                      />
                    </label>

                    <label className="field">
                      <span>Knowledge Context</span>
                      <textarea
                        rows={3}
                        value={knowledgeContextDraft}
                        onChange={(e) => setKnowledgeContextDraft(e.target.value)}
                      />
                    </label>
                  </div>

                  <div className="controls-row">
                    <label className="field">
                      <span>Opening Style</span>
                      <select
                        value={openingStyleDraft}
                        onChange={(e) => setOpeningStyleDraft(e.target.value as 'open_welcome' | 'adaptive')}
                      >
                        <option value="open_welcome">Open Welcome</option>
                        <option value="adaptive">Adaptive (No Opening)</option>
                      </select>
                    </label>

                    <label className="field">
                      <span>LLM Provider</span>
                      <select
                        value={llmProviderDraft}
                        onChange={(e) => setLlmProviderDraft(e.target.value)}
                      >
                        <option value="gemini">Gemini (Free Tier)</option>
                        <option value="ollama">Ollama (Local)</option>
                      </select>
                    </label>

                    <label className="field">
                      <span>Max Sentences</span>
                      <input
                        type="number"
                        min={1}
                        max={10}
                        value={maxSentencesDraft}
                        onChange={(e) => setMaxSentencesDraft(Number(e.target.value) || 3)}
                      />
                    </label>
                  </div>

                  {openingStyleDraft === 'open_welcome' && (
                    <label className="field">
                      <span>Optional Welcome Message</span>
                      <input
                        type="text"
                        value={greetingDraft}
                        onChange={(e) => setGreetingDraft(e.target.value)}
                      />
                    </label>
                  )}

                  <div>
                    <button className="btn primary" type="submit" disabled={!agent || isSavingAgent}>
                      {isSavingAgent ? 'Saving...' : 'Save Settings'}
                    </button>
                  </div>
                </form>
              </section>
            )}

            {agentSubTab === 'voices' && (
              <section className="card">
                <div className="card-header">
                  <h2>Device TTS Voices ({voices.length})</h2>
                </div>
                <div className="voices-list">
                  {voices.length === 0 ? (
                    <p className="note">No browser voices reported yet on this device.</p>
                  ) : (
                    voices.map((v, i) => (
                      <div key={`${v.name}-${i}`} className="voice-item">
                        <span>{v.name}</span>
                        <code>{v.lang}</code>
                      </div>
                    ))
                  )}
                </div>
              </section>
            )}
          </div>
        )}
      </div>
    </div>
  );
}

export default App;
