import { ApiError, request } from '../api';

export type AdminUser = {
  id: number;
  name: string;
  email: string;
  last_login_at: string | null;
};

export type AdminBlockType = 'paragraph' | 'prayer' | 'heading';

export type AdminBlock = {
  type: AdminBlockType;
  body: string;
};

export type AdminDevotion = {
  date: string;
  language: string;
  exists: boolean;
  legacy_exists: boolean;
  source: 'translation' | 'legacy_fallback' | 'empty';
  read_verse: string;
  title: string;
  verse: string;
  blocks: AdminBlock[];
  updated_at: string | null;
};

export type AdminMonthLanguage = {
  code: string;
  name: string;
  native_name: string;
  exists: boolean;
  title: string | null;
};

export type AdminMonthRow = {
  date: string;
  legacy_exists: boolean;
  languages: AdminMonthLanguage[];
};

export type AdminPreviewDevotion = {
  language: string;
  date: string;
  read_verse: string;
  title: string;
  verse: string;
  blocks: AdminBlock[];
};

export type AdminPreviewEditor = {
  month_year: string | null;
  language: string;
  title: string;
  quote: string | null;
  quote_reference: string | null;
  content: string;
};

export type UploadPreview = {
  language: string | null;
  month: number | null;
  year: number | null;
  devotions: AdminPreviewDevotion[];
  editors_message: AdminPreviewEditor | null;
  warnings: string[];
  archived_as?: string | null;
  ai_fixed?: boolean;
};

export type AdminUpload = {
  id: number;
  uuid: string;
  kind: 'devotions' | 'editors_message';
  original_name: string;
  mime: string;
  size: number;
  sha256: string;
  language: string | null;
  month: number | null;
  year: number | null;
  status: 'extracted' | 'imported' | 'failed';
  warnings: string[];
  error: string | null;
  imported_at: string | null;
  created_at: string | null;
  preview?: UploadPreview | null;
};

export type LoginResponse = {
  token: string;
  token_type: string;
  expires_in: number;
  user: AdminUser;
};

export type ImportSummary = {
  devotions?: number;
  created?: number;
  updated?: number;
  skipped?: number;
  dates?: string[];
  editors_message?: { month_year: string; language: string; created: boolean };
  warnings?: string[];
};

export type BookEditorStatus = {
  exists: boolean;
  auto_translate: boolean;
  title: string | null;
  quote: string;
  quote_reference: string;
  content: string;
};

export type BookCoverStatus = {
  exists: boolean;
  auto_translate: boolean;
  verse: string;
  verse_reference: string;
  has_image: boolean;
};

export type BookBackStatus = {
  exists: boolean;
  auto_translate: boolean;
  title: string;
  message: string;
  verse: string;
  verse_reference: string;
  has_image: boolean;
};

export type BookLanguageStatus = {
  code: string;
  name: string;
  native_name: string;
  days_in_month: number;
  ready_days: number;
  missing_dates: string[];
  editors_message: BookEditorStatus;
  extras: { cover: BookCoverStatus; back: BookBackStatus };
  complete: boolean;
  missing: string[];
  generated: boolean;
  generated_at: string | null;
};

export type BookStatus = {
  year: number;
  month: number;
  month_name: string;
  month_year: string;
  languages: BookLanguageStatus[];
};

const TOKEN_KEY = 'hd_admin_token';

export function getToken(): string | null {
  try {
    const raw = localStorage.getItem(TOKEN_KEY);

    if (!raw) {
      return null;
    }

    const parsed = JSON.parse(raw) as { token?: string; expiresAt?: number };

    if (!parsed.token || !parsed.expiresAt || Date.now() >= parsed.expiresAt) {
      localStorage.removeItem(TOKEN_KEY);
      return null;
    }

    return parsed.token;
  } catch {
    return null;
  }
}

export function storeToken(token: string, expiresIn: number): void {
  try {
    localStorage.setItem(TOKEN_KEY, JSON.stringify({ token, expiresAt: Date.now() + expiresIn * 1000 }));
  } catch {
    // Ignore storage errors.
  }
}

export function clearToken(): void {
  try {
    localStorage.removeItem(TOKEN_KEY);
  } catch {
    // Ignore storage errors.
  }
}

async function admin<T>(path: string, init: RequestInit = {}): Promise<T> {
  const token = getToken();

  try {
    return await request<T>(path, { ...init, token });
  } catch (error) {
    if (error instanceof ApiError && error.status === 401) {
      clearToken();
      window.dispatchEvent(new Event('hd-admin-unauthorized'));
    }

    throw error;
  }
}

export const adminApi = {
  login: (email: string, password: string) =>
    request<LoginResponse>('/api/v1/admin/login', {
      method: 'POST',
      body: JSON.stringify({ email, password }),
    }),

  me: () => admin<{ data: AdminUser }>('/api/v1/admin/me').then((r) => r.data),

  logout: () => admin<{ message: string }>('/api/v1/admin/logout', { method: 'POST' }),

  month: (year: number, month: number) =>
    admin<{ data: AdminMonthRow[] }>(`/api/v1/admin/devotions?month=${month}&year=${year}`).then((r) => r.data),

  devotion: (date: string, language: string) =>
    admin<{ data: AdminDevotion }>(`/api/v1/admin/devotions/${date}?language=${encodeURIComponent(language)}`).then(
      (r) => r.data,
    ),

  createDevotion: (payload: {
    date: string;
    language: string;
    read_verse: string;
    title: string;
    verse: string;
    blocks: AdminBlock[];
  }) =>
    admin<{ message: string; data: AdminDevotion }>('/api/v1/admin/devotions', {
      method: 'POST',
      body: JSON.stringify(payload),
    }),

  updateDevotion: (
    date: string,
    payload: { language: string; read_verse: string; title: string; verse: string; blocks: AdminBlock[] },
  ) =>
    admin<{ message: string; data: AdminDevotion }>(`/api/v1/admin/devotions/${date}`, {
      method: 'PUT',
      body: JSON.stringify(payload),
    }),

  translateDevotion: (date: string, language: string) =>
    admin<{ data: { date: string; language: string; read_verse: string; title: string; verse: string; blocks: AdminBlock[] } }>(
      `/api/v1/admin/devotions/${date}/translate`,
      { method: 'POST', body: JSON.stringify({ language }) },
    ).then((response) => response.data),

  uploads: () => admin<{ data: AdminUpload[] }>('/api/v1/admin/uploads').then((r) => r.data),

  upload: (id: number) => admin<{ data: AdminUpload }>(`/api/v1/admin/uploads/${id}`).then((r) => r.data),

  createUpload: (form: FormData) =>
    admin<{ message: string; data: AdminUpload }>('/api/v1/admin/uploads', {
      method: 'POST',
      body: form,
    }),

  importUpload: (id: number, dates?: string[]) =>
    admin<{ message: string; data: AdminUpload; imported: ImportSummary }>(`/api/v1/admin/uploads/${id}/import`, {
      method: 'POST',
      body: JSON.stringify(dates && dates.length > 0 ? { dates } : {}),
    }),

  bookStatus: (year: number, month: number) =>
    admin<{ data: BookStatus }>(`/api/v1/admin/books/status?month=${month}&year=${year}`).then((r) => r.data),

  saveBookExtras: (form: FormData) =>
    admin<{ message: string; data: BookStatus }>('/api/v1/admin/books/extras', {
      method: 'POST',
      body: form,
    }).then((r) => r.data),

  saveBookEditor: (form: FormData) =>
    admin<{ message: string; data: BookStatus }>('/api/v1/admin/books/editor', {
      method: 'POST',
      body: form,
    }).then((r) => r.data),

  generateBook: async (language: string, year: number, month: number): Promise<{ blob: Blob; filename: string }> => {
    const token = getToken();
    let response: Response;

    try {
      response = await fetch('/api/v1/admin/books/generate', {
        method: 'POST',
        headers: {
          Accept: 'application/pdf, application/json',
          'Content-Type': 'application/json',
          ...(token ? { Authorization: `Bearer ${token}` } : {}),
        },
        body: JSON.stringify({ language, month, year }),
      });
    } catch {
      throw new ApiError('The server cannot be reached. Please try again.', 0);
    }

    if (!response.ok) {
      let body: { message?: string; errors?: Record<string, string[]> } | null = null;

      try {
        body = (await response.json()) as { message?: string; errors?: Record<string, string[]> };
      } catch {
        body = null;
      }

      if (response.status === 401) {
        clearToken();
        window.dispatchEvent(new Event('hd-admin-unauthorized'));
      }

      throw new ApiError(body?.message ?? `The PDF book could not be generated (${response.status}).`, response.status, body?.errors);
    }

    const blob = await response.blob();
    const disposition = response.headers.get('Content-Disposition') ?? '';
    const match = /filename\*?=(?:UTF-8'')?"?([^";]+)"?/i.exec(disposition);
    const filename = match ? decodeURIComponent(match[1]) : `${language.toUpperCase()}-${year}.pdf`;

    return { blob, filename };
  },
};

export function validationMessages(error: unknown): string[] {
  if (error instanceof ApiError) {
    if (error.errors) {
      return Object.values(error.errors).flat();
    }

    return [error.message];
  }

  return [error instanceof Error ? error.message : 'Something went wrong. Please try again.'];
}
