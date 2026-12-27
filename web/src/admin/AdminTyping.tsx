import { useEffect } from 'react';
import { transliterateWord, type TypingLanguage } from './translit';

export type AdminTypingLang = 'en' | TypingLanguage;

export const TYPING_OPTIONS: { code: AdminTypingLang; label: string }[] = [
  { code: 'en', label: 'English (off)' },
  { code: 'ta', label: 'தமிழ் · Tamil' },
  { code: 'te', label: 'తెలుగు · Telugu' },
  { code: 'hi', label: 'हिन्दी · Hindi' },
];

const STORAGE_KEY = 'hd_admin_typing_lang';

export function readTypingLanguage(): AdminTypingLang {
  try {
    const stored = localStorage.getItem(STORAGE_KEY);
    if (stored === 'ta' || stored === 'te' || stored === 'hi' || stored === 'en') {
      return stored;
    }
  } catch {
    // Ignore private mode storage errors.
  }

  return 'en';
}

export function saveTypingLanguage(language: AdminTypingLang): void {
  try {
    localStorage.setItem(STORAGE_KEY, language);
  } catch {
    // Ignore private mode storage errors.
  }
}

type FieldState = {
  /** Text before the word that is still typed in English letters. */
  base: string;
  /** The English letters typed for the current word. */
  raw: string;
  /** Text after the current word (when the caret is in the middle). */
  suffix: string;
};

type EditableField = HTMLInputElement | HTMLTextAreaElement;

function isEditable(target: EventTarget | null): target is EditableField {
  if (target instanceof HTMLTextAreaElement) {
    return !target.readOnly && !target.disabled && target.dataset.noTranslit === undefined;
  }

  if (target instanceof HTMLInputElement) {
    const type = (target.getAttribute('type') ?? 'text').toLowerCase();
    const allowed = ['text', 'search', 'url', 'tel'];

    return allowed.includes(type) && !target.readOnly && !target.disabled && target.dataset.noTranslit === undefined;
  }

  return false;
}

const NAV_KEYS = new Set([
  'ArrowLeft',
  'ArrowRight',
  'ArrowUp',
  'ArrowDown',
  'Home',
  'End',
  'PageUp',
  'PageDown',
  'Delete',
  'Escape',
  'Tab',
]);

function setFieldValue(field: EditableField, value: string, caret: number): void {
  const proto = field instanceof HTMLTextAreaElement ? HTMLTextAreaElement.prototype : HTMLInputElement.prototype;
  const setter = Object.getOwnPropertyDescriptor(proto, 'value')?.set;

  if (setter) {
    setter.call(field, value);
  } else {
    field.value = value;
  }

  try {
    field.setSelectionRange(caret, caret);
  } catch {
    // Some input types do not support selection.
  }
}

/**
 * Lets the admin type in English letters and see the chosen language in every
 * text input and text area of the admin panel. Installed only while the admin
 * shell is open, so public pages keep normal typing.
 */
export function useAdminTransliteration(language: AdminTypingLang, active: boolean): void {
  useEffect(() => {
    if (!active || language === 'en') {
      return;
    }

    const states = new WeakMap<EditableField, FieldState>();
    const target = language;

    const reset = (event: Event) => {
      if (isEditable(event.target)) {
        states.delete(event.target);
      }
    };

    const onKeyDown = (event: KeyboardEvent) => {
      if (!isEditable(event.target)) {
        return;
      }

      // Enter in a single-line input does not fire an input event, so end the
      // word here. Enter in a textarea commits through its input event.
      const enterCommit = event.key === 'Enter' && event.target instanceof HTMLInputElement;

      if (NAV_KEYS.has(event.key) || enterCommit) {
        states.delete(event.target);
      }
    };

    const onInput = (event: Event) => {
      const field = event.target as EventTarget | null;

      if (!isEditable(field)) {
        return;
      }

      const input = event as InputEvent;
      const data = input.data ?? '';
      const type = input.inputType ?? '';
      let state = states.get(field);

      if (!state) {
        // First keystroke in this field, or typing after a click/move. Find
        // the text before and after the inserted letters.
        if (type !== 'insertText' || !/^[A-Za-z]+$/.test(data)) {
          return;
        }

        const caret = field.selectionStart ?? field.value.length;
        const insertedAt = Math.max(0, caret - data.length);
        const beforeInsert = field.value.slice(0, insertedAt) + field.value.slice(caret);
        state = {
          base: beforeInsert.slice(0, insertedAt),
          raw: '',
          suffix: beforeInsert.slice(insertedAt),
        };
        states.set(field, state);
      }

      if (type === 'insertText' && /^[A-Za-z]+$/.test(data)) {
        state.raw += data;
        const converted = transliterateWord(state.raw, target);
        const caret = state.base.length + converted.length;
        setFieldValue(field, state.base + converted + state.suffix, caret);
        return;
      }

      if (type.startsWith('delete') && state.raw.length > 0) {
        if (type === 'deleteContentBackward') {
          state.raw = state.raw.slice(0, -1);
        } else if (type === 'deleteWordBackward' || type === 'deleteSoftLineBackward') {
          state.raw = state.raw.replace(/[A-Za-z]+$/, '');
        } else {
          state.raw = '';
        }

        const converted = transliterateWord(state.raw, target);
        const caret = state.base.length + converted.length;
        setFieldValue(field, state.base + converted + state.suffix, caret);
        return;
      }

      // A space, punctuation, delete or paste ends the current word. The
      // converted word stays as it is; start fresh from the caret position.
      const caret = field.selectionStart ?? field.value.length;
      states.set(field, {
        base: field.value.slice(0, caret),
        raw: '',
        suffix: field.value.slice(caret),
      });
    };

    document.addEventListener('input', onInput, true);
    document.addEventListener('focusin', reset, true);
    document.addEventListener('focusout', reset, true);
    document.addEventListener('pointerdown', reset, true);
    document.addEventListener('keydown', onKeyDown, true);

    return () => {
      document.removeEventListener('input', onInput, true);
      document.removeEventListener('focusin', reset, true);
      document.removeEventListener('focusout', reset, true);
      document.removeEventListener('pointerdown', reset, true);
      document.removeEventListener('keydown', onKeyDown, true);
    };
  }, [language, active]);
}

export function AdminTypingBar({
  language,
  onChange,
}: {
  language: AdminTypingLang;
  onChange: (language: AdminTypingLang) => void;
}) {
  return (
    <div className="admin-typing">
      <div className="admin-typing__inner">
        <span className="admin-typing__label">Typing language</span>
        <div className="admin-typing__options" role="group" aria-label="Admin typing language">
          {TYPING_OPTIONS.map((option) => (
            <button
              key={option.code}
              type="button"
              className={`admin-typing__option ${language === option.code ? 'is-active' : ''}`}
              aria-pressed={language === option.code}
              onClick={() => onChange(option.code)}
            >
              {option.label}
            </button>
          ))}
        </div>
        <p className="admin-typing__hint">
          {language === 'en'
            ? 'English typing. Pick a language to type in English letters and get that language in every admin text box.'
            : 'Type in English letters (for example "yesu"). Every text box in the admin panel shows the word in this language as you type.'}
        </p>
      </div>
    </div>
  );
}
