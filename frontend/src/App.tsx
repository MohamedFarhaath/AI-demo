import { useEffect, useMemo, useState } from 'react';
import './App.css';
import { useBrowserSpeech } from './hooks/useBrowserSpeech';
import { voiceApi } from './services/api';
import {
  LANGUAGE_OPTIONS,
  toBcp47,
  type Agent,
  type HealthResponse,
  type TranscriptEntry,
} from './types/voice';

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
    stopSpeaking,
  } = useBrowserSpeech();

  const [health, setHealth] = useState<HealthResponse | null>(null);
  const [agent, setAgent] = useState<Agent | null>(null);
  const [agentVersion, setAgentVersion] = useState<number>(1);
  const [sessionId, setSessionId] = useState<number | null>(null);
  const [selectedLang, setSelectedLang] = useState<string>('auto');
  const [customLang, setCustomLang] = useState<string>('fr-FR');
  const [lastConfirmedLang, setLastConfirmedLang] = useState<string>('en');
  const [transcript, setTranscript] = useState<TranscriptEntry[]>([]);
  const [manualText, setManualText] = useState<string>('');
  const [isProcessing, setIsProcessing] = useState<boolean>(false);
  const [errorBanner, setErrorBanner] = useState<string | null>(null);
  const [statusNote, setStatusNote] = useState<string | null>(null);

  // Agent settings form state
  const [greetingDraft, setGreetingDraft] = useState<string>('');
  const [instructionsDraft, setInstructionsDraft] = useState<string>('');
  const [llmProviderDraft, setLlmProviderDraft] = useState<string>('gemini');
  const [maxSentencesDraft, setMaxSentencesDraft] = useState<number>(3);
  const [isSavingAgent, setIsSavingAgent] = useState<boolean>(false);

  const loadInitialData = async () => {
    setErrorBanner(null);
    try {
      const [h, list] = await Promise.all([voiceApi.health(), voiceApi.listAgents()]);
      setHealth(h);
      const firstAgent = list.agents[0];
      if (firstAgent) {
        const detail = await voiceApi.getAgent(firstAgent.id);
        setAgent(detail.agent);
        setAgentVersion(detail.latest_version);
        setGreetingDraft(detail.agent.greeting);
        setInstructionsDraft(detail.agent.system_instructions);
        setLlmProviderDraft(detail.agent.llm_provider);
        setMaxSentencesDraft(detail.agent.max_reply_sentences);
        setLastConfirmedLang(detail.agent.default_language || 'en');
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

      const ttsResult = speak(res.reply_text, res.voice_id || res.detected_language);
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
        greeting: greetingDraft,
        system_instructions: instructionsDraft,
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
    <div className="app-shell">
      <header className="topbar">
        <div>
          <h1>LMC AI Voice Agent</h1>
          <p className="subtitle">Phase 1 Multilingual Browser Prototype (Web Speech + Laravel + React)</p>
        </div>
        <div className="badges">
          <span className={`badge ${health ? 'ok' : 'warn'}`}>
            Backend: {health ? `OK (${health.providers.llm.active})` : 'Offline'}
          </span>
          <span className={`badge ${isSttSupported ? 'ok' : 'warn'}`}>
            STT: {isSttSupported ? 'Web Speech Ready' : 'Unsupported (Use Chrome/Edge)'}
          </span>
          <span className={`badge ${isTtsSupported ? 'ok' : 'warn'}`}>
            TTS: {isTtsSupported ? `${voices.length} device voices` : 'Unsupported'}
          </span>
        </div>
      </header>

      {errorBanner && (
        <div className="alert error" role="alert">
          <strong>Error:</strong> {errorBanner}
          <button className="link-btn" onClick={() => setErrorBanner(null)}>Dismiss</button>
        </div>
      )}

      {statusNote && (
        <div className="alert info">
          {statusNote}
        </div>
      )}

      <main className="grid">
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
              <select
                value={selectedLang}
                onChange={(e) => setSelectedLang(e.target.value)}
              >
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
            Note: Browser speech transcripts may be imperfect, especially for Sinhala/Tamil. Web Speech requires Chrome/Edge and an internet connection.
          </p>

          <div className="transcript">
            {transcript.length === 0 ? (
              <div className="empty-state">Click <strong>Start Session</strong> to begin talking with the agent.</div>
            ) : (
              transcript.map((entry) => (
                <div key={entry.id} className={`msg ${entry.role}`}>
                  <div className="msg-meta">
                    <strong>{entry.role === 'user' ? 'You' : 'Agent'}</strong>
                    <span className="lang-badge">{entry.language}</span>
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

        <aside className="sidebar">
          <section className="card">
            <div className="card-header">
              <h2>Agent Settings (v{agentVersion})</h2>
            </div>
            <form className="settings-form" onSubmit={handleSaveAgent}>
              <label className="field">
                <span>Greeting</span>
                <textarea
                  rows={2}
                  value={greetingDraft}
                  onChange={(e) => setGreetingDraft(e.target.value)}
                />
              </label>

              <label className="field">
                <span>System Instructions</span>
                <textarea
                  rows={6}
                  value={instructionsDraft}
                  onChange={(e) => setInstructionsDraft(e.target.value)}
                />
              </label>

              <div className="controls-row">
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

              <button className="btn primary" type="submit" disabled={!agent || isSavingAgent}>
                {isSavingAgent ? 'Saving...' : 'Save Settings'}
              </button>
            </form>
          </section>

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
        </aside>
      </main>
    </div>
  );
}

export default App;
