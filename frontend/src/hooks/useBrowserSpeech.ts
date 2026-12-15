import { useCallback, useEffect, useRef, useState } from 'react';
import { toBcp47 } from '../types/voice';

interface SpeechRecognitionAlternativeLike {
  transcript: string;
  confidence: number;
}

interface SpeechRecognitionResultLike {
  isFinal: boolean;
  0: SpeechRecognitionAlternativeLike;
}

interface SpeechRecognitionEventLike {
  results: ArrayLike<SpeechRecognitionResultLike>;
}

interface SpeechRecognitionErrorEventLike {
  error: string;
}

interface SpeechRecognitionLike {
  lang: string;
  interimResults: boolean;
  maxAlternatives: number;
  continuous: boolean;
  onresult: ((event: SpeechRecognitionEventLike) => void) | null;
  onerror: ((event: SpeechRecognitionErrorEventLike) => void) | null;
  onend: (() => void) | null;
  start: () => void;
  stop: () => void;
}

declare global {
  interface Window {
    SpeechRecognition?: new () => SpeechRecognitionLike;
    webkitSpeechRecognition?: new () => SpeechRecognitionLike;
  }
}

export interface SttResult {
  transcript: string;
  confidence: number;
  sttMs: number;
}

export interface TtsResult {
  spoken: boolean;
  warning?: string;
}

export function useBrowserSpeech() {
  const RecognitionCtor =
    typeof window !== 'undefined'
      ? window.SpeechRecognition || window.webkitSpeechRecognition
      : undefined;

  const isSttSupported = Boolean(RecognitionCtor);
  const isTtsSupported = typeof window !== 'undefined' && 'speechSynthesis' in window;

  const [voices, setVoices] = useState<SpeechSynthesisVoice[]>([]);
  const [isListening, setIsListening] = useState(false);
  const [isSpeaking, setIsSpeaking] = useState(false);

  const recognitionRef = useRef<SpeechRecognitionLike | null>(null);
  const audioRef = useRef<HTMLAudioElement | null>(null);
  const startTimeRef = useRef<number>(0);

  useEffect(() => {
    if (!isTtsSupported) return;

    const loadVoices = () => {
      setVoices(window.speechSynthesis.getVoices());
    };

    loadVoices();
    window.speechSynthesis.addEventListener('voiceschanged', loadVoices);
    return () => {
      window.speechSynthesis.removeEventListener('voiceschanged', loadVoices);
    };
  }, [isTtsSupported]);

  const startListening = useCallback(
    (
      bcp47Lang: string,
      onResult: (result: SttResult) => void,
      onError: (message: string) => void
    ) => {
      if (!RecognitionCtor) {
        onError('Web Speech Recognition is not supported in this browser. Please use Chrome or Edge.');
        return;
      }

      if (isTtsSupported) {
        window.speechSynthesis.cancel();
      }

      try {
        const recognition = new RecognitionCtor();
        recognition.lang = toBcp47(bcp47Lang);
        recognition.interimResults = false;
        recognition.maxAlternatives = 1;
        recognition.continuous = false;

        let gotResult = false;
        startTimeRef.current = performance.now();

        recognition.onresult = (event) => {
          gotResult = true;
          const sttMs = Math.max(1, Math.round(performance.now() - startTimeRef.current));
          const first = event.results[0]?.[0];
          const transcript = first?.transcript?.trim() ?? '';
          const confidence = typeof first?.confidence === 'number' ? first.confidence : 0.85;
          onResult({ transcript, confidence, sttMs });
        };

        recognition.onerror = (event) => {
          setIsListening(false);
          const err = event.error;
          if (err === 'not-allowed' || err === 'service-not-allowed') {
            onError('Microphone permission was denied. Allow mic access in your browser settings.');
          } else if (err === 'no-speech') {
            onError('No speech detected. Please hold/click Speak and talk clearly.');
          } else if (err === 'network') {
            onError('Browser speech recognition network error. Web Speech requires an internet connection.');
          } else if (err !== 'aborted') {
            onError(`Speech recognition error: ${err}`);
          }
        };

        recognition.onend = () => {
          setIsListening(false);
          if (!gotResult) {
            // Handled by onerror or user stop
          }
        };

        recognitionRef.current = recognition;
        setIsListening(true);
        recognition.start();
      } catch (err) {
        setIsListening(false);
        onError(err instanceof Error ? err.message : 'Failed to start microphone.');
      }
    },
    [RecognitionCtor, isTtsSupported]
  );

  const stopListening = useCallback(() => {
    try {
      recognitionRef.current?.stop();
    } catch {
      // ignore if already stopped
    }
    setIsListening(false);
  }, []);

  const findVoiceForLanguage = useCallback(
    (langOrVoiceHint: string): SpeechSynthesisVoice | null => {
      if (!voices.length) return null;
      const target = langOrVoiceHint.trim().toLowerCase();
      const base = target.split('-')[0];

      return (
        voices.find((v) => v.name.toLowerCase() === target) ||
        voices.find((v) => v.lang.toLowerCase() === target) ||
        voices.find((v) => v.lang.toLowerCase().startsWith(`${base}-`) || v.lang.toLowerCase() === base) ||
        null
      );
    },
    [voices]
  );

  const speak = useCallback(
    (text: string, langOrVoiceHint: string): TtsResult => {
      if (!isTtsSupported) {
        return {
          spoken: false,
          warning: 'Browser speechSynthesis is not supported; showing text reply only.',
        };
      }

      const matchedVoice = findVoiceForLanguage(langOrVoiceHint);
      if (!matchedVoice) {
        return {
          spoken: false,
          warning: `No browser TTS voice found for '${langOrVoiceHint}' on this device; showing text reply only.`,
        };
      }

      window.speechSynthesis.cancel();
      const utterance = new SpeechSynthesisUtterance(text);
      utterance.voice = matchedVoice;
      utterance.lang = matchedVoice.lang;

      utterance.onstart = () => setIsSpeaking(true);
      utterance.onend = () => setIsSpeaking(false);
      utterance.onerror = () => setIsSpeaking(false);

      window.speechSynthesis.speak(utterance);
      return { spoken: true };
    },
    [findVoiceForLanguage, isTtsSupported]
  );

  const stopSpeaking = useCallback(() => {
    if (audioRef.current) {
      audioRef.current.pause();
      audioRef.current.currentTime = 0;
      audioRef.current = null;
    }
    if (isTtsSupported) {
      window.speechSynthesis.cancel();
    }
    setIsSpeaking(false);
  }, [isTtsSupported]);

  const playReplyAudio = useCallback(
    (text: string, langOrVoiceHint: string, replyAudioUrl?: string | null): TtsResult => {
      stopSpeaking();

      if (replyAudioUrl) {
        try {
          const audio = new Audio(replyAudioUrl);
          audioRef.current = audio;
          audio.onplay = () => setIsSpeaking(true);
          audio.onended = () => {
            audioRef.current = null;
            setIsSpeaking(false);
          };
          audio.onerror = () => {
            audioRef.current = null;
            setIsSpeaking(false);
            speak(text, langOrVoiceHint);
          };
          void audio.play().catch(() => {
            audioRef.current = null;
            setIsSpeaking(false);
            speak(text, langOrVoiceHint);
          });
          return { spoken: true };
        } catch {
          return speak(text, langOrVoiceHint);
        }
      }

      return speak(text, langOrVoiceHint);
    },
    [speak, stopSpeaking]
  );

  useEffect(() => {
    return () => {
      if (audioRef.current) {
        audioRef.current.pause();
        audioRef.current = null;
      }
      if (isTtsSupported) {
        window.speechSynthesis.cancel();
      }
    };
  }, [isTtsSupported]);

  return {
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
  };
}
