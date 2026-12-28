import { useCallback, useEffect, useRef, useState, type FormEvent } from 'react';
import { apiUrl } from '../api';
import { MONTHS, parseISO, todayISO } from '../date';
import {
  adminApi,
  validationMessages,
  type BookLanguageStatus,
  type BookStatus,
} from './adminApi';

type ResultState = {
  tone: 'ok' | 'error';
  text: string;
} | null;

function formatWhen(value: string | null): string {
  if (!value) return '—';
  const date = new Date(value);
  return Number.isNaN(date.getTime()) ? value : date.toLocaleString();
}

function clearInput(ref: { current: HTMLInputElement | null }): void {
  if (ref.current) {
    ref.current.value = '';
  }
}

function escapeHtml(value: string): string {
  return value.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

// Add a print bar to the book page. The browser prints the page to PDF, so the
// server needs no Chrome. The bar is hidden when the page is printed.
function printPageHtml(bookHtml: string, filename: string): string {
  const head =
    '<style>' +
    '.hd-print-bar{position:fixed;top:0;left:0;right:0;z-index:99999;display:flex;flex-wrap:wrap;align-items:center;justify-content:center;gap:14px;padding:10px 16px;background:#0e3b2e;color:#fff6df;font:600 14px/1.4 Arial,sans-serif;box-shadow:0 4px 14px rgba(0,0,0,.25);}' +
    '.hd-print-bar button{padding:8px 18px;border:0;border-radius:999px;background:#f4c35a;color:#2b1a08;font:700 14px Arial,sans-serif;cursor:pointer;}' +
    '.hd-print-bar small{font-weight:400;opacity:.9;}' +
    '@media print{.hd-print-bar{display:none!important;}}' +
    '</style>';
  const bar =
    '<div class="hd-print-bar"><button type="button" onclick="window.print()">Print / Save as PDF</button>' +
    '<small>In the print dialog, choose \u201cSave as PDF\u201d as the printer. File name: ' +
    escapeHtml(filename) +
    '</small></div>';
  const script =
    '<script>document.title=' +
    JSON.stringify(filename.replace(/\.pdf$/i, '')) +
    ';window.addEventListener("load",function(){window.setTimeout(function(){window.print();},500);});<' +
    '/script>';
  let html = bookHtml;
  html = html.includes('</head>') ? html.replace('</head>', head + '</head>') : head + html;
  html = html.includes('</body>') ? html.replace('</body>', bar + script + '</body>') : html + bar + script;

  return html;
}

export function AdminBooks() {
  const now = parseISO(todayISO());
  const [year, setYear] = useState(now.getFullYear());
  const [month, setMonth] = useState(now.getMonth() + 1);

  const [status, setStatus] = useState<BookStatus | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [working, setWorking] = useState('');
  const [result, setResult] = useState<ResultState>(null);

  const years = Array.from({ length: now.getFullYear() - 2002 + 2 }, (_, index) => now.getFullYear() + 1 - index);

  const load = useCallback((targetYear: number, targetMonth: number) => {
    setLoading(true);
    setError('');

    adminApi
      .bookStatus(targetYear, targetMonth)
      .then(setStatus)
      .catch((caught) => {
        setStatus(null);
        setError(validationMessages(caught).join(' '));
      })
      .finally(() => setLoading(false));
  }, []);

  useEffect(() => {
    load(year, month);
  }, [year, month, load]);

  const openPrint = async (language: BookLanguageStatus) => {
    const popup = window.open('', '_blank');

    if (!popup) {
      setResult({
        tone: 'error',
        text: 'The browser blocked the print window. Allow pop-ups for this site and try again.',
      });
      return;
    }

    popup.document.write('<p style="font:16px Arial,sans-serif;padding:24px">Making the book page…</p>');
    setWorking(`print:${language.code}`);
    setResult(null);

    try {
      const { html, filename } = await adminApi.bookHtml(language.code, year, month);
      const blob = new Blob([printPageHtml(html, filename)], { type: 'text/html;charset=utf-8' });
      const url = URL.createObjectURL(blob);
      popup.location.replace(url);
      window.setTimeout(() => URL.revokeObjectURL(url), 120000);

      setResult({
        tone: 'ok',
        text: `The print page opened in a new tab. In the print dialog choose \u201cSave as PDF\u201d and save ${filename}. Then use \u201cUpload saved PDF\u201d for ${language.name} to publish it on the Downloads page.`,
      });
    } catch (caught) {
      popup.close();
      setResult({ tone: 'error', text: validationMessages(caught).join(' ') });
    } finally {
      setWorking('');
    }
  };

  const uploadPdf = async (language: BookLanguageStatus, file: File) => {
    setWorking(`upload:${language.code}`);
    setResult(null);

    try {
      const form = new FormData();
      form.append('language', language.code);
      form.append('month', String(month));
      form.append('year', String(year));
      form.append('file', file);
      const latest = await adminApi.uploadBookPdf(form);
      setStatus(latest);
      setResult({
        tone: 'ok',
        text: `${file.name} is saved. The Downloads page now offers this book for ${language.name}.`,
      });
    } catch (caught) {
      setResult({ tone: 'error', text: validationMessages(caught).join(' ') });
    } finally {
      setWorking('');
    }
  };

  return (
    <div className="admin-books">
      <div className="admin-card">
        <div className="admin-editor__head">
          <div>
            <p className="eyebrow">MONTHLY PDF BOOK · ONE LANGUAGE</p>
            <h2>Build the monthly book</h2>
          </div>
        </div>

        <p className="admin-hint">
          The book uses one selected language only. It has a colourful cover like the printed magazine, the Editor's
          desk, one page for each day of the month, and a premium last page. You can build the book when every day
          exists for that language. The Editor's desk for other languages is translated from English when you did not
          upload one. Empty pages are added at the end so the total page count can be divided by 4 for printing.
          Click \u201cOpen print page\u201d, choose \u201cSave as PDF\u201d in the browser print dialog, then click
          \u201cUpload saved PDF\u201d to publish it. The book is offered on the Downloads page in place of the
          imported PDF for that month. The imported file stays safe.
        </p>

        <div className="admin-grid-2">
          <label className="admin-field">
            <span>Month</span>
            <select
              value={month}
              onChange={(event) => {
                setMonth(Number(event.target.value));
                setResult(null);
              }}
            >
              {MONTHS.map((name, index) => (
                <option key={name} value={index + 1}>
                  {name}
                </option>
              ))}
            </select>
          </label>
          <label className="admin-field">
            <span>Year</span>
            <select
              value={year}
              onChange={(event) => {
                setYear(Number(event.target.value));
                setResult(null);
              }}
            >
              {years.map((value) => (
                <option key={value} value={value}>
                  {value}
                </option>
              ))}
            </select>
          </label>
        </div>
      </div>

      {(result || error) && (
        <div className="admin-card admin-preview">
          {error && (
            <div className="admin-alert admin-alert--error" role="alert">
              {error}
            </div>
          )}
          {result && (
            <div className={`admin-alert ${result.tone === 'ok' ? 'admin-alert--ok' : 'admin-alert--error'}`} role="status">
              {result.text}
            </div>
          )}
        </div>
      )}

      <div className="admin-card">
        <div className="admin-editor__head">
          <div>
            <p className="eyebrow">BOOK STATUS · {status?.month_year ?? `${MONTHS[month - 1]} ${year}`}</p>
            <h2>Languages for {status?.month_name ?? MONTHS[month - 1]} {year}</h2>
          </div>
          <button
            type="button"
            className="btn btn--ghost btn--small"
            onClick={() => load(year, month)}
            disabled={loading || working !== ''}
          >
            Refresh
          </button>
        </div>

        {loading && <p className="small-note">Checking the month data…</p>}

        {!loading && status && status.languages.length > 0 && (
          <div className="admin-book-list">
            {status.languages.map((language) => {
              const missingParts: string[] = [];
              const editorReady = language.editors_message.exists || language.editors_message.auto_translate;
              const editorLabel = language.editors_message.exists
                ? '✓'
                : language.editors_message.auto_translate
                  ? 'auto from English'
                  : 'missing';
              const cover = language.extras.cover;
              const back = language.extras.back;

              if (language.missing_dates.length > 0) {
                missingParts.push(
                  `${language.missing_dates.length} devotion day(s): ${language.missing_dates.slice(0, 8).join(', ')}${
                    language.missing_dates.length > 8 ? ' …' : ''
                  }`,
                );
              }

              if (!editorReady) {
                missingParts.push(`Editor's desk for ${status.month_year}`);
              }

              return (
                <div
                  key={language.code}
                  className={`admin-book-row ${language.complete ? 'is-ready' : 'is-waiting'}`}
                >
                  <div className="admin-book-row__name">
                    <strong>{language.native_name}</strong>
                    <small>
                      {language.name} · {language.code.toUpperCase()}
                    </small>
                  </div>

                  <div className="admin-book-row__chips">
                    <span className={`admin-chip ${language.ready_days === language.days_in_month ? 'is-ok' : 'is-bad'}`}>
                      Devotions {language.ready_days}/{language.days_in_month}
                    </span>
                    <span className={`admin-chip ${editorReady ? 'is-ok' : 'is-bad'}`}>
                      Editor's desk {editorLabel}
                    </span>
                    <span className={`admin-chip ${cover.exists ? 'is-ok' : ''}`}>
                      Cover {cover.exists ? '✓' : cover.auto_translate ? 'auto from English' : 'default'}
                    </span>
                    <span className={`admin-chip ${back.exists ? 'is-ok' : ''}`}>
                      Last page {back.exists ? '✓' : back.auto_translate ? 'auto from English' : 'default'}
                    </span>
                    <span className={`admin-chip ${language.complete ? 'is-ok' : 'is-bad'}`}>
                      {language.complete ? 'Ready' : 'Needs input'}
                    </span>
                  </div>

                  {missingParts.length > 0 && (
                    <p className="admin-book-row__missing">Missing: {missingParts.join(' · ')}</p>
                  )}

                  {language.complete && (
                    <p className="admin-book-row__meta">
                      {language.generated
                        ? `Last generated ${formatWhen(language.generated_at)}.`
                        : 'All month data is ready. Not generated yet.'}
                    </p>
                  )}

                  <div className="admin-book-row__actions">
                    {language.generated && (
                      <a
                        className="btn btn--ghost btn--small"
                        href={apiUrl(`/api/v1/downloads/${year}/${month}/${language.code}`)}
                        target="_blank"
                        rel="noreferrer"
                      >
                        Open current PDF
                      </a>
                    )}
                    <button
                      type="button"
                      className="btn btn--gold btn--small"
                      onClick={() => openPrint(language)}
                      disabled={!language.complete || working !== ''}
                      title={language.complete ? undefined : 'Add the missing input first.'}
                    >
                      {working === `print:${language.code}`
                        ? 'Opening print page…'
                        : language.generated
                          ? 'Rebuild PDF book (print page)'
                          : 'Open print page'}
                    </button>
                    {language.complete && (
                      <label
                        className={`btn btn--ghost btn--small admin-book-upload${working !== '' ? ' is-disabled' : ''}`}
                        title="Choose the PDF you saved from the print dialog."
                      >
                        {working === `upload:${language.code}` ? 'Saving PDF…' : 'Upload saved PDF'}
                        <input
                          type="file"
                          accept="application/pdf,.pdf"
                          hidden
                          disabled={working !== ''}
                          onChange={(event) => {
                            const file = event.target.files?.[0];
                            event.target.value = '';
                            if (file) {
                              void uploadPdf(language, file);
                            }
                          }}
                        />
                      </label>
                    )}
                  </div>
                </div>
              );
            })}
          </div>
        )}

        {!loading && status && status.languages.length === 0 && (
          <p className="small-note">No active languages were found.</p>
        )}
      </div>

      {status && status.languages.length > 0 && (
        <BookPagesCard status={status} year={year} month={month} onStatus={setStatus} />
      )}
    </div>
  );
}

function BookPagesCard({
  status,
  year,
  month,
  onStatus,
}: {
  status: BookStatus;
  year: number;
  month: number;
  onStatus: (status: BookStatus) => void;
}) {
  const [selected, setSelected] = useState(status.languages[0]?.code ?? 'en');

  useEffect(() => {
    if (!status.languages.some((language) => language.code === selected) && status.languages[0]) {
      setSelected(status.languages[0].code);
    }
  }, [status, selected]);

  const language = status.languages.find((item) => item.code === selected) ?? status.languages[0];

  if (!language) {
    return null;
  }

  return (
    <div className="admin-card admin-book-pages">
      <div className="admin-editor__head">
        <div>
          <p className="eyebrow">COVER · EDITOR'S CHOICE · LAST PAGE</p>
          <h2>Upload the extra pages</h2>
        </div>
      </div>

      <p className="admin-hint">
        These pages are optional. Add the verse, the message and an image for the cover and the last page, and the
        Editor's choice text. When a language has no Editor's choice, cover verse or last-page text, the English text
        is translated into that language for the book. If you do not upload an image, the book draws a picture that
        matches the verse or the message. You can also load the text from a JSON file.
      </p>

      <div className="admin-book-pages__langs">
        {status.languages.map((item) => (
          <button
            key={item.code}
            type="button"
            className={`admin-chip admin-book-pages__lang ${item.code === language.code ? 'is-active' : ''}`}
            onClick={() => setSelected(item.code)}
          >
            {item.native_name} · {item.code.toUpperCase()}
          </button>
        ))}
      </div>

      <BookPagesForm
        key={`${language.code}-${year}-${month}`}
        language={language}
        year={year}
        month={month}
        onStatus={onStatus}
      />
    </div>
  );
}

function BookPagesForm({
  language,
  year,
  month,
  onStatus,
}: {
  language: BookLanguageStatus;
  year: number;
  month: number;
  onStatus: (status: BookStatus) => void;
}) {
  const editor = language.editors_message;
  const cover = language.extras.cover;
  const back = language.extras.back;

  const [editorTitle, setEditorTitle] = useState(editor.title ?? '');
  const [editorQuote, setEditorQuote] = useState(editor.quote);
  const [editorQuoteReference, setEditorQuoteReference] = useState(editor.quote_reference);
  const [editorContent, setEditorContent] = useState(editor.content);
  const [editorFile, setEditorFile] = useState<File | null>(null);

  const [coverVerse, setCoverVerse] = useState(cover.verse);
  const [coverReference, setCoverReference] = useState(cover.verse_reference);
  const [coverImage, setCoverImage] = useState<File | null>(null);
  const [coverRemoveImage, setCoverRemoveImage] = useState(false);
  const [coverFile, setCoverFile] = useState<File | null>(null);

  const [backTitle, setBackTitle] = useState(back.title);
  const [backMessage, setBackMessage] = useState(back.message);
  const [backVerse, setBackVerse] = useState(back.verse);
  const [backReference, setBackReference] = useState(back.verse_reference);
  const [backImage, setBackImage] = useState<File | null>(null);
  const [backRemoveImage, setBackRemoveImage] = useState(false);
  const [backFile, setBackFile] = useState<File | null>(null);

  const [working, setWorking] = useState(false);
  const [result, setResult] = useState<ResultState>(null);

  const editorFileRef = useRef<HTMLInputElement>(null);
  const coverImageRef = useRef<HTMLInputElement>(null);
  const coverFileRef = useRef<HTMLInputElement>(null);
  const backImageRef = useRef<HTMLInputElement>(null);
  const backFileRef = useRef<HTMLInputElement>(null);

  const extrasForm = (
    kind: 'cover' | 'back',
    fields: { verse: string; verse_reference: string; title: string; message: string },
    image: File | null,
    removeImage: boolean,
    file: File | null,
  ): FormData => {
    const form = new FormData();
    form.append('language', language.code);
    form.append('month', String(month));
    form.append('year', String(year));
    form.append('kind', kind);
    form.append('verse', fields.verse);
    form.append('verse_reference', fields.verse_reference);
    form.append('title', fields.title);
    form.append('message', fields.message);

    if (image) form.append('image', image);
    if (removeImage) form.append('remove_image', '1');
    if (file) form.append('file', file);

    return form;
  };

  const save = async (event: FormEvent) => {
    event.preventDefault();
    setWorking(true);
    setResult(null);

    try {
      if (editorContent.trim() !== '' || editorFile) {
        const editorForm = new FormData();
        editorForm.append('language', language.code);
        editorForm.append('month', String(month));
        editorForm.append('year', String(year));
        editorForm.append('title', editorTitle);
        editorForm.append('quote', editorQuote);
        editorForm.append('quote_reference', editorQuoteReference);
        editorForm.append('content', editorContent);
        if (editorFile) editorForm.append('file', editorFile);
        await adminApi.saveBookEditor(editorForm);
      }

      await adminApi.saveBookExtras(
        extrasForm(
          'cover',
          { verse: coverVerse, verse_reference: coverReference, title: '', message: '' },
          coverImage,
          coverRemoveImage,
          coverFile,
        ),
      );
      const latest = await adminApi.saveBookExtras(
        extrasForm(
          'back',
          { verse: backVerse, verse_reference: backReference, title: backTitle, message: backMessage },
          backImage,
          backRemoveImage,
          backFile,
        ),
      );

      onStatus(latest);
      setResult({ tone: 'ok', text: 'Cover, Editor\'s choice and last page saved for this language.' });
      setEditorFile(null);
      setCoverImage(null);
      setCoverFile(null);
      setBackImage(null);
      setBackFile(null);
      setCoverRemoveImage(false);
      setBackRemoveImage(false);
      clearInput(editorFileRef);
      clearInput(coverImageRef);
      clearInput(coverFileRef);
      clearInput(backImageRef);
      clearInput(backFileRef);
    } catch (caught) {
      setResult({ tone: 'error', text: validationMessages(caught).join(' ') });
    } finally {
      setWorking(false);
    }
  };

  return (
    <form onSubmit={save}>
      {result && (
        <div className={`admin-alert ${result.tone === 'ok' ? 'admin-alert--ok' : 'admin-alert--error'}`} role="status">
          {result.text}
        </div>
      )}

      <div className="admin-book-pages__section">
        <h3>Editor's choice</h3>
        <p className={`admin-book-pages__note ${editor.exists ? 'is-ready' : editor.auto_translate ? 'is-auto' : ''}`}>
          {editor.exists
            ? 'Your Editor\'s choice is used in the book.'
            : editor.auto_translate
              ? 'Not added for this language. The English Editor\'s desk will be translated into this language for the book.'
              : 'Not added. Add the Editor\'s choice here, or add the English one so it can be translated.'}
        </p>
        <div className="admin-grid-2">
          <label className="admin-field">
            <span>Title</span>
            <input value={editorTitle} onChange={(event) => setEditorTitle(event.target.value)} maxLength={255} />
          </label>
          <label className="admin-field">
            <span>Quote reference</span>
            <input
              value={editorQuoteReference}
              onChange={(event) => setEditorQuoteReference(event.target.value)}
              maxLength={120}
            />
          </label>
        </div>
        <label className="admin-field">
          <span>Quote</span>
          <input value={editorQuote} onChange={(event) => setEditorQuote(event.target.value)} maxLength={2000} />
        </label>
        <label className="admin-field">
          <span>Editor's choice text</span>
          <textarea
            value={editorContent}
            onChange={(event) => setEditorContent(event.target.value)}
            rows={6}
            placeholder="Leave empty to use the translated English Editor's desk."
          />
        </label>
        <label className="admin-field">
          <span>Upload Editor's choice (JSON)</span>
          <input
            ref={editorFileRef}
            type="file"
            accept=".json,application/json,.txt"
            onChange={(event) => setEditorFile(event.target.files?.[0] ?? null)}
          />
          <small>Keys: title, quote, quote_reference, content.</small>
        </label>
      </div>

      <div className="admin-book-pages__section">
        <h3>Cover page</h3>
        <p className={`admin-book-pages__note ${cover.exists ? 'is-ready' : cover.auto_translate ? 'is-auto' : ''}`}>
          {cover.exists
            ? 'Your cover verse and picture are used.'
            : cover.auto_translate
              ? 'Not added for this language. The English cover text will be translated for the book.'
              : 'Not added. The cover uses the Editor\'s quote or the first devotion verse, with a picture that matches it.'}
        </p>
        <label className="admin-field">
          <span>Cover verse</span>
          <textarea
            value={coverVerse}
            onChange={(event) => setCoverVerse(event.target.value)}
            rows={2}
            maxLength={500}
          />
        </label>
        <label className="admin-field">
          <span>Verse reference</span>
          <input
            value={coverReference}
            onChange={(event) => setCoverReference(event.target.value)}
            maxLength={150}
          />
        </label>
        <div className="admin-grid-2">
          <label className="admin-field">
            <span>Cover image (JPG, PNG or WebP)</span>
            <input
              ref={coverImageRef}
              type="file"
              accept="image/jpeg,image/png,image/webp"
              onChange={(event) => setCoverImage(event.target.files?.[0] ?? null)}
            />
            <small>The picture should match the cover verse.</small>
          </label>
          <label className="admin-field">
            <span>Upload cover text (JSON)</span>
            <input
              ref={coverFileRef}
              type="file"
              accept=".json,application/json,.txt"
              onChange={(event) => setCoverFile(event.target.files?.[0] ?? null)}
            />
            <small>Keys: verse, verse_reference.</small>
          </label>
        </div>
        {cover.has_image && (
          <label className="admin-check">
            <input
              type="checkbox"
              checked={coverRemoveImage}
              onChange={(event) => setCoverRemoveImage(event.target.checked)}
            />
            Remove the current cover image
          </label>
        )}
      </div>

      <div className="admin-book-pages__section">
        <h3>Last page</h3>
        <p className={`admin-book-pages__note ${back.exists ? 'is-ready' : back.auto_translate ? 'is-auto' : ''}`}>
          {back.exists
            ? 'Your last-page text and picture are used.'
            : back.auto_translate
              ? 'Not added for this language. The English last-page text will be translated for the book.'
              : 'Not added. The last page shows the contact card, with a picture that matches the message.'}
        </p>
        <div className="admin-grid-2">
          <label className="admin-field">
            <span>Title</span>
            <input value={backTitle} onChange={(event) => setBackTitle(event.target.value)} maxLength={255} />
          </label>
          <label className="admin-field">
            <span>Verse reference</span>
            <input
              value={backReference}
              onChange={(event) => setBackReference(event.target.value)}
              maxLength={150}
            />
          </label>
        </div>
        <label className="admin-field">
          <span>Verse</span>
          <textarea
            value={backVerse}
            onChange={(event) => setBackVerse(event.target.value)}
            rows={2}
            maxLength={500}
          />
        </label>
        <label className="admin-field">
          <span>Message</span>
          <textarea
            value={backMessage}
            onChange={(event) => setBackMessage(event.target.value)}
            rows={3}
            maxLength={600}
          />
          <small>Short message, up to 600 characters.</small>
        </label>
        <div className="admin-grid-2">
          <label className="admin-field">
            <span>Last-page image (JPG, PNG or WebP)</span>
            <input
              ref={backImageRef}
              type="file"
              accept="image/jpeg,image/png,image/webp"
              onChange={(event) => setBackImage(event.target.files?.[0] ?? null)}
            />
            <small>The picture should match the message.</small>
          </label>
          <label className="admin-field">
            <span>Upload last-page text (JSON)</span>
            <input
              ref={backFileRef}
              type="file"
              accept=".json,application/json,.txt"
              onChange={(event) => setBackFile(event.target.files?.[0] ?? null)}
            />
            <small>Keys: title, message, verse, verse_reference.</small>
          </label>
        </div>
        {back.has_image && (
          <label className="admin-check">
            <input
              type="checkbox"
              checked={backRemoveImage}
              onChange={(event) => setBackRemoveImage(event.target.checked)}
            />
            Remove the current last-page image
          </label>
        )}
      </div>

      <div className="admin-book-pages__actions">
        <button type="submit" className="btn btn--gold btn--small" disabled={working}>
          {working ? 'Saving pages…' : 'Save cover, Editor\'s choice and last page'}
        </button>
        <span className="small-note">Saved for {language.native_name} only.</span>
      </div>
    </form>
  );
}
