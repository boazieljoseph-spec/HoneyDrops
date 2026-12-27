import { createContext, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import { api, type Language } from './api';

export const FALLBACK_LANGUAGES: Language[] = [
  { code: 'en', name: 'English', native_name: 'English', direction: 'ltr' },
  { code: 'ta', name: 'Tamil', native_name: 'தமிழ்', direction: 'ltr' },
  { code: 'te', name: 'Telugu', native_name: 'తెలుగు', direction: 'ltr' },
  { code: 'hi', name: 'Hindi', native_name: 'हिन्दी', direction: 'ltr' },
];

type LanguageContextValue = {
  languages: Language[];
  language: Language;
  setLanguageCode: (code: string) => void;
};

const LanguageContext = createContext<LanguageContextValue>({
  languages: FALLBACK_LANGUAGES,
  language: FALLBACK_LANGUAGES[0],
  setLanguageCode: () => undefined,
});

function readStored(): string {
  try {
    return localStorage.getItem('hd_language') || 'en';
  } catch {
    return 'en';
  }
}

export function LanguageProvider({ children }: { children: ReactNode }) {
  const [languages, setLanguages] = useState<Language[]>(FALLBACK_LANGUAGES);
  const [code, setCode] = useState<string>(readStored);

  useEffect(() => {
    api
      .languages()
      .then((list) => {
        if (list.length > 0) {
          setLanguages(list);
        }
      })
      .catch(() => undefined);
  }, []);

  useEffect(() => {
    document.documentElement.lang = code;

    try {
      localStorage.setItem('hd_language', code);
    } catch {
      // Ignore private mode storage errors.
    }
  }, [code]);

  const value = useMemo<LanguageContextValue>(
    () => ({
      languages,
      language: languages.find((item) => item.code === code) ?? languages[0] ?? FALLBACK_LANGUAGES[0],
      setLanguageCode: setCode,
    }),
    [languages, code],
  );

  return <LanguageContext.Provider value={value}>{children}</LanguageContext.Provider>;
}

export function useLanguage(): LanguageContextValue {
  return useContext(LanguageContext);
}

export function languageLabel(languages: Language[], code: string): string {
  return languages.find((item) => item.code === code)?.native_name ?? code.toUpperCase();
}

export function languageName(languages: Language[], code: string): string {
  return languages.find((item) => item.code === code)?.name ?? code.toUpperCase();
}
