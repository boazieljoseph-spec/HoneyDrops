import { useEffect, useState } from 'react';
import { speak, speechSupported, stopSpeaking } from '../speech';
import { IconPlay, IconStop } from './icons';

type ListenButtonProps = {
  text: string;
  langCode: string;
  label?: string;
  stopLabel?: string;
  className?: string;
};

export function ListenButton({
  text,
  langCode,
  label = 'Listen to this devotion',
  stopLabel = 'Stop listening',
  className = 'btn btn--ghost btn--small',
}: ListenButtonProps) {
  const [speaking, setSpeaking] = useState(false);
  const supported = speechSupported();

  useEffect(() => {
    if (!speaking) {
      return undefined;
    }

    return () => stopSpeaking();
  }, [speaking]);

  if (!supported) {
    return null;
  }

  const toggle = () => {
    if (speaking) {
      stopSpeaking();
      setSpeaking(false);
      return;
    }

    if (speak(text, langCode, () => setSpeaking(false))) {
      setSpeaking(true);
    }
  };

  return (
    <button type="button" className={className} onClick={toggle} aria-pressed={speaking}>
      {speaking ? <IconStop size={14} /> : <IconPlay size={14} />}
      {speaking ? stopLabel : label}
    </button>
  );
}
