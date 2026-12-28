export type Language = {
  code: string;
  name: string;
  native_name: string;
  direction: string;
};

export type Block = {
  type: 'paragraph' | 'prayer' | 'heading';
  body: string;
};

export type Devotion = {
  date: string;
  language: string;
  requested_language: string;
  is_fallback: boolean;
  read_verse: string;
  read_reference: string;
  title: string;
  verse: string;
  read_minutes: number;
  blocks: Block[];
  available_languages: string[];
  read: string;
  sub_title: string;
  paragraph_1: string;
  paragraph_2: string;
  prayer: string;
};

export type DevotionSummary = {
  date: string;
  language: string;
  is_fallback: boolean;
  title: string;
  read_verse: string;
  read_reference: string;
};

export type CalendarDay = {
  date: string;
  native: boolean;
  available: boolean;
};

export type EditorMessage = {
  month_year: string;
  language: string;
  requested_language: string;
  is_fallback: boolean;
  title: string;
  quote: string;
  quote_reference: string;
  content: string;
  paragraphs: string[];
  available_languages: string[];
};

export type EditorMessageIndexItem = {
  month_year: string;
  sort: string;
  languages: string[];
};

export type DownloadItem = {
  language: string;
  language_name: string;
  native_name: string;
  year: number;
  month: number;
  month_name: string;
  filename: string;
  size: number;
  url: string;
  generated?: boolean;
};

export type DownloadMeta = {
  years: number[];
  languages: string[];
};

export type DownloadFilters = {
  year?: number;
  month?: number;
  language?: string;
};

export class ApiError extends Error {
  status: number;
  errors?: Record<string, string[]>;
  data?: unknown;

  constructor(message: string, status: number, errors?: Record<string, string[]>, data?: unknown) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.errors = errors;
    this.data = data;
  }
}

type RequestOptions = RequestInit & { token?: string | null };

const runtimeBase = (
  (typeof window !== 'undefined' && (window as unknown as { __HD_BASE__?: string }).__HD_BASE__) ||
  ''
).replace(/\/+$/, '');

const apiBaseUrl =
  (import.meta.env.VITE_API_BASE_URL ?? '').trim().replace(/\/+$/, '') || runtimeBase;

export function apiUrl(path: string): string {
  return `${apiBaseUrl}${path.startsWith('/') ? path : `/${path}`}`;
}

// Prefix a public file path (for example /images/logo.png) with the app base
// path so it loads from /prepare/... instead of the domain root.
export function assetUrl(path: string): string {
  return `${runtimeBase}${path.startsWith('/') ? path : `/${path}`}`;
}

export async function request<T>(path: string, options: RequestOptions = {}): Promise<T> {
  const { token, ...init } = options;
  const headers = new Headers(init.headers ?? {});
  headers.set('Accept', 'application/json');

  if (token) {
    headers.set('Authorization', `Bearer ${token}`);
  }

  const isFormData = typeof FormData !== 'undefined' && init.body instanceof FormData;

  if (init.body && !isFormData && !headers.has('Content-Type')) {
    headers.set('Content-Type', 'application/json');
  }

  let response: Response;

  try {
    response = await fetch(apiUrl(path), { ...init, headers });
  } catch {
    throw new ApiError('The server cannot be reached. Please try again.', 0);
  }

  const text = await response.text();
  let payload: unknown = null;

  try {
    payload = text ? JSON.parse(text) : null;
  } catch {
    payload = null;
  }

  if (!response.ok) {
    const body = (payload ?? {}) as { message?: string; errors?: Record<string, string[]>; data?: unknown };
    throw new ApiError(body.message ?? `The request failed (${response.status}).`, response.status, body.errors, body.data);
  }

  return payload as T;
}

function query(params: Record<string, string | number | undefined>): string {
  const search = new URLSearchParams();

  Object.entries(params).forEach(([key, value]) => {
    if (value !== undefined && value !== '') {
      search.set(key, String(value));
    }
  });

  return search.toString();
}

export const api = {
  languages: () => request<{ data: Language[] }>('/api/v1/languages').then((r) => r.data),

  today: (language: string) =>
    request<{ data: Devotion }>(`/api/v1/devotions/today?${query({ language })}`).then((r) => r.data),

  devotion: (date: string, language: string) =>
    request<{ data: Devotion }>(`/api/v1/devotions/${date}?${query({ language })}`).then((r) => r.data),

  month: (year: number, month: number, language: string) =>
    request<{ data: DevotionSummary[] }>(`/api/v1/devotions?${query({ month, year, language })}`).then((r) => r.data),

  calendar: (year: number, month: number, language: string) =>
    request<{ data: CalendarDay[] }>(`/api/v1/devotions/calendar?${query({ month, year, language })}`).then((r) => r.data),

  editorMessages: () => request<{ data: EditorMessageIndexItem[] }>('/api/v1/editors-message').then((r) => r.data),

  editorMessage: (monthYear: string, language: string) =>
    request<{ data: EditorMessage }>(
      `/api/v1/editors-message/${encodeURIComponent(monthYear)}?${query({ language })}`,
    ).then((r) => r.data),

  downloads: (filters: DownloadFilters = {}) =>
    request<{ data: DownloadItem[]; meta: DownloadMeta }>(
      `/api/v1/downloads?${query({ year: filters.year, month: filters.month, language: filters.language })}`,
    ),
};

export function errorMessage(error: unknown): string {
  if (error instanceof ApiError) {
    if (error.errors) {
      const first = Object.values(error.errors)[0];
      if (first && first.length > 0) {
        return first[0];
      }
    }

    return error.message;
  }

  return error instanceof Error ? error.message : 'Something went wrong. Please try again.';
}
