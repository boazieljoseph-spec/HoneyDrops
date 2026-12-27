const SPEECH_LANG: Record<string, string> = {
  en: 'en-IN',
  ta: 'ta-IN',
  te: 'te-IN',
  hi: 'hi-IN',
};

export function speechSupported(): boolean {
  return typeof window !== 'undefined' && 'speechSynthesis' in window && typeof SpeechSynthesisUtterance !== 'undefined';
}

export function speak(text: string, languageCode: string, onEnd?: () => void): boolean {
  if (!speechSupported()) {
    return false;
  }

  window.speechSynthesis.cancel();

  const utterance = new SpeechSynthesisUtterance(text);
  utterance.lang = SPEECH_LANG[languageCode] ?? 'en-IN';
  utterance.rate = 0.95;
  utterance.onend = () => onEnd?.();
  utterance.onerror = () => onEnd?.();
  window.speechSynthesis.speak(utterance);

  return true;
}

export function stopSpeaking(): void {
  if (speechSupported()) {
    window.speechSynthesis.cancel();
  }
}
