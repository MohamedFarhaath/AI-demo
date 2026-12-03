# LMC AI Voice Platform — Phase 1 Multilingual Browser Prototype

A zero-cost, SRS-compatible Phase 1 prototype for a multilingual AI voice agent built with **React + TypeScript (Vite)** and **Laravel 13 (PHP 8.3)**.

- **STT & TTS (Phase 1 Browser Mode):** Uses the browser's free Web Speech API (`SpeechRecognition` / `webkitSpeechRecognition` + `speechSynthesis`), while keeping server-side `SpeechToTextProvider` and `TextToSpeechProvider` interfaces intact for future cloud/local adapters.
- **LLM:** Uses **Gemini free tier** (Google AI Studio API key) by default or **Ollama** locally, behind a unified `LLMProvider` interface.

---

## Architecture (SRS "Mode A" Modular Pipeline)

```mermaid
flowchart LR
    Mic[Browser Mic] -->|Web Speech STT| UI[React + TS Frontend]
    UI -->|POST /api/v1/agents/id/test/turn| API[Laravel v1 API]
    API --> VTS[VoiceTurnService]
    VTS --> PM[ProviderManager]
    PM -->|HTTP| Gemini[GeminiLLM]
    PM -->|HTTP| Ollama[OllamaLLM]
    VTS -->|JSON: detected_language + reply + voice_id| UI
    UI -->|Web Speech TTS| Speaker[Browser Audio Output]
```

---

## Setup & Run Instructions

### 1. Backend (`/backend`)
```powershell
cd backend
composer install
copy .env.example .env
php artisan key:generate
```

Edit `backend/.env`:
- Set `GEMINI_API_KEY=...` (from Google AI Studio) **or** set `VOICE_LLM_PROVIDER=ollama` with Ollama running locally.
- On XAMPP Windows, ensure `extension=pdo_sqlite` is enabled in `php.ini` (or configure MySQL `DB_CONNECTION=mysql`).

Run migrations, seed the default agent, and start the API:
```powershell
php artisan migrate --seed
php artisan serve --port=8000
```

### 2. Frontend (`/frontend`)
```powershell
cd frontend
npm install
copy .env.example .env
npm run dev
```

Open `http://localhost:5173` in **Google Chrome** or **Microsoft Edge**.

---

## How to Add a New Provider (STT, TTS, or LLM)

Adding a new provider requires **zero changes** to controllers or `VoiceTurnService`:

1. **Create the provider class** in `backend/app/Services/Voice/Providers/` implementing the matching contract in `backend/app/Services/Voice/Contracts/`:
   - `SpeechToTextProvider::transcribe(string $audioPath): array`
   - `LLMProvider::generate(array $messages, string $systemPrompt): string`
   - `TextToSpeechProvider::synthesize(string $text, string $language): array` (throw `UnsupportedLanguageException` if unsupported)
2. **Use Laravel's `Http` client** inside the provider (never leak API keys in responses or logs).
3. **Register it in `backend/config/voice.php`** under `stt.drivers`, `tts.drivers`, or `llm.drivers` and set the `.env` driver name (e.g., `VOICE_LLM_PROVIDER=my_provider`).

---

## Known Limitations (Browser Speech Mode)

- **Browser support:** `SpeechRecognition` is supported in **Chrome** and **Edge** only (Firefox/Safari lack full Web Speech STT support).
- **Internet required:** Even though there are no API fees, Chrome/Edge sends microphone audio to the browser vendor's speech service.
- **Voice availability:** `speechSynthesis.getVoices()` depends on the user's OS/device. If no voice is installed for a detected language (e.g., Sinhala or Tamil on some machines), the app displays a warning and shows the text reply without crashing.
- **Sinhala / Tamil STT accuracy:** Browser recognition accuracy for `si-LK` and `ta-IN` varies by accent and mic quality; test and record results below.

---

## Language Test Checklist

| Test Case | Input Language | Expected Behavior | Status | Notes |
| --- | --- | --- | --- | --- |
| 1. English | `en-US` | Replies in English, speaks with `en` voice | Pending manual browser test | |
| 2. Sinhala | `si-LK` | Replies in Sinhala (`si`), speaks if `si` voice installed or warns cleanly | Pending manual browser test | |
| 3. Tamil | `ta-IN` | Replies in Tamil (`ta`), speaks if `ta` voice installed or warns cleanly | Pending manual browser test | |
| 4. Mid-session switch | `en` $\rightarrow$ `si` $\rightarrow$ `ta` | LLM detects switch, updates `current_language`, logs in `test_sessions.metadata` | Verified in feature tests | |
| 5. Unsupported voice | `fr` (not in `voice_map`) | Returns text reply + warning, no crash | Verified in feature tests | |
