import { useCallback, useEffect, useState, type FormEvent } from 'react';
import { ApiError } from '../api';
import { useLanguage } from '../language';
import {
  adminApi,
  validationMessages,
  type AdminUpload,
  type ImportSummary,
} from './adminApi';
import { IconCheck } from '../components/icons';

type ResultState = {
  tone: 'ok' | 'error';
  text: string;
} | null;

function formatWhen(value: string | null): string {
  if (!value) return '—';
  const date = new Date(value);
  return Number.isNaN(date.getTime()) ? value : date.toLocaleString();
}

export function AdminUploads() {
  const { languages } = useLanguage();

  const [kind, setKind] = useState<'devotions' | 'editors_message'>('devotions');
  const [file, setFile] = useState<File | null>(null);
  const [language, setLanguage] = useState('');
  const [month, setMonth] = useState('');
  const [year, setYear] = useState('');
  const [uploading, setUploading] = useState(false);
  const [uploadErrors, setUploadErrors] = useState<string[]>([]);

  const [preview, setPreview] = useState<AdminUpload | null>(null);
  const [checkedDates, setCheckedDates] = useState<Record<string, boolean>>({});
  const [importing, setImporting] = useState(false);
  const [result, setResult] = useState<ResultState>(null);

  const [history, setHistory] = useState<AdminUpload[]>([]);
  const [historyLoading, setHistoryLoading] = useState(true);

  const loadHistory = useCallback(() => {
    setHistoryLoading(true);
    adminApi
      .uploads()
      .then(setHistory)
      .catch((error) => setResult({ tone: 'error', text: validationMessages(error).join(' ') }))
      .finally(() => setHistoryLoading(false));
  }, []);

  useEffect(() => {
    loadHistory();
  }, [loadHistory]);

  const showUpload = (upload: AdminUpload) => {
    setPreview(upload);
    setResult(null);
    const checks: Record<string, boolean> = {};
    upload.preview?.devotions.forEach((item) => {
      checks[item.date] = true;
    });
    setCheckedDates(checks);
  };

  const submit = async (event: FormEvent) => {
    event.preventDefault();
    setUploadErrors([]);
    setResult(null);

    if (!file) {
      setUploadErrors(['Choose a PDF or JSON file first.']);
      return;
    }

    const form = new FormData();
    form.append('kind', kind);
    form.append('file', file);

    if (language) form.append('language', language);
    if (month) form.append('month', month);
    if (year) form.append('year', year);

    setUploading(true);

    try {
      const response = await adminApi.createUpload(form);
      showUpload(response.data);
      setResult({ tone: 'ok', text: response.message });
      setFile(null);
      loadHistory();
    } catch (error) {
      setUploadErrors(validationMessages(error));

      if (error instanceof ApiError && error.data && typeof error.data === 'object' && 'id' in (error.data as object)) {
        showUpload(error.data as AdminUpload);
      }

      loadHistory();
    } finally {
      setUploading(false);
    }
  };

  const runImport = async () => {
    if (!preview) return;
    setImporting(true);
    setResult(null);

    try {
      const dates =
        preview.kind === 'devotions'
          ? Object.entries(checkedDates)
              .filter(([, checked]) => checked)
              .map(([date]) => date)
          : undefined;

      if (preview.kind === 'devotions' && (!dates || dates.length === 0)) {
        setResult({ tone: 'error', text: 'Select at least one devotion to import.' });
        setImporting(false);
        return;
      }

      const response = await adminApi.importUpload(preview.id, dates);
      setPreview(response.data);
      setResult({ tone: 'ok', text: describeImport(response.imported) });
      loadHistory();
    } catch (error) {
      setResult({ tone: 'error', text: validationMessages(error).join(' ') });
    } finally {
      setImporting(false);
    }
  };

  const viewUpload = async (id: number) => {
    try {
      const upload = await adminApi.upload(id);
      showUpload(upload);
    } catch (error) {
      setResult({ tone: 'error', text: validationMessages(error).join(' ') });
    }
  };

  const previewDevotions = preview?.preview?.devotions ?? [];
  const previewEditor = preview?.preview?.editors_message ?? null;
  const selectedCount = Object.values(checkedDates).filter(Boolean).length;
  const imported = preview?.status === 'imported';

  return (
    <div className="admin-uploads">
      <div className="admin-card">
        <div className="admin-editor__head">
          <div>
            <p className="eyebrow">UPLOAD · EXTRACT · PREVIEW · IMPORT</p>
            <h2>Add devotions from a PDF or JSON file</h2>
          </div>
        </div>

        <p className="admin-hint">
          Upload a monthly PDF such as <strong>TA-DEC-2026.pdf</strong> (the file name gives language, month and year) or a
          JSON file in the exact format below. PDF import reads English, Tamil, Telugu and Hindi monthlies. Choose the
          language in the form if the file name does not show it. For Tamil, Telugu and Hindi, AI text fix corrects
          broken letters before the preview when it is set up on the server. The PDF is also saved to the Downloads
          archive for that language. The file is extracted first. Nothing is saved until you press Import.
        </p>

        {uploadErrors.length > 0 && (
          <div className="admin-alert admin-alert--error" role="alert">
            {uploadErrors.map((message) => (
              <p key={message}>{message}</p>
            ))}
          </div>
        )}

        <form className="admin-upload-form" onSubmit={submit}>
          <label className="admin-field">
            <span>What are you uploading?</span>
            <select value={kind} onChange={(event) => setKind(event.target.value as 'devotions' | 'editors_message')}>
              <option value="devotions">Daily devotions (PDF or JSON)</option>
              <option value="editors_message">Editor's message (JSON)</option>
            </select>
          </label>

          <label className="admin-field">
            <span>File (PDF or JSON, up to 20 MB)</span>
            <input
              type="file"
              accept=".pdf,.json,application/pdf,application/json"
              onChange={(event) => setFile(event.target.files?.[0] ?? null)}
            />
          </label>

          <div className="admin-grid-3">
            <label className="admin-field">
              <span>Language (optional)</span>
              <select value={language} onChange={(event) => setLanguage(event.target.value)}>
                <option value="">Use the file</option>
                {languages.map((item) => (
                  <option key={item.code} value={item.code}>
                    {item.name}
                  </option>
                ))}
              </select>
            </label>
            <label className="admin-field">
              <span>Month (optional)</span>
              <select value={month} onChange={(event) => setMonth(event.target.value)}>
                <option value="">Use the file</option>
                {Array.from({ length: 12 }, (_, index) => (
                  <option key={index + 1} value={String(index + 1)}>
                    {new Date(2026, index, 1).toLocaleString('en', { month: 'long' })}
                  </option>
                ))}
              </select>
            </label>
            <label className="admin-field">
              <span>Year (optional)</span>
              <input
                type="number"
                min={2000}
                max={2100}
                value={year}
                placeholder="2026"
                onChange={(event) => setYear(event.target.value)}
              />
            </label>
          </div>

          <button type="submit" className="btn btn--gold" disabled={uploading}>
            {uploading ? 'Uploading and extracting…' : 'Upload and extract'}
          </button>
        </form>

        <details className="admin-format">
          <summary>Show the JSON format</summary>
          <pre>{`{
  "language": "ta",
  "month": 12,
  "year": 2026,
  "devotions": [
    {
      "date": "2026-12-25",
      "read_verse": "Read: Isaiah 9:1-7",
      "title": "…",
      "verse": "…",
      "blocks": [
        { "type": "paragraph", "body": "…" },
        { "type": "paragraph", "body": "…" },
        { "type": "prayer", "body": "…" }
      ]
    }
  ]
}`}</pre>
          <p className="small-note">
            Block types: paragraph, prayer, heading. The old shape with DailyDevotion, read, sub_title, paragraph_1,
            paragraph_2 and prayer is also accepted. Editor's message JSON:{' '}
            {'{"language":"en","month_year":"DEC2026","title":"…","quote":"…","quote_reference":"John 1:14","content":"…"}'}
          </p>
        </details>
      </div>

      {(preview || result) && (
        <div className="admin-card admin-preview">
          {result && (
            <div className={`admin-alert ${result.tone === 'ok' ? 'admin-alert--ok' : 'admin-alert--error'}`} role="status">
              {result.text}
            </div>
          )}

          {preview && (
            <>
              <div className="admin-preview__head">
                <div>
                  <p className="eyebrow">PREVIEW · UPLOAD #{preview.id}</p>
                  <h2>{preview.original_name}</h2>
                </div>
                <div className="admin-preview__badges">
                  <span className={`admin-status ${preview.status === 'failed' ? 'is-missing' : preview.status === 'imported' ? 'is-done' : ''}`}>
                    {preview.status}
                  </span>
                  <span className="admin-status">{preview.kind === 'devotions' ? 'Devotions' : "Editor's message"}</span>
                </div>
              </div>

              {preview.error && <div className="admin-alert admin-alert--error">{preview.error}</div>}

              {preview.preview?.warnings && preview.preview.warnings.length > 0 && (
                <ul className="admin-warnings">
                  {preview.preview.warnings.map((warning, index) => (
                    <li key={index}>{warning}</li>
                  ))}
                </ul>
              )}

              {preview.preview?.archived_as && (
                <p className="small-note">
                  Saved to the Downloads archive as <strong>{preview.preview.archived_as}</strong> for language{' '}
                  <strong>{preview.language}</strong>.
                </p>
              )}

              {preview.preview?.ai_fixed && (
                <p className="small-note">
                  AI text fix was applied to this text. Check the preview before import.
                </p>
              )}

              {preview.kind === 'devotions' && (
                <>
                  {previewDevotions.length > 0 ? (
                    <>
                      <div className="admin-preview__toolbar">
                        <span>
                          {selectedCount} of {previewDevotions.length} selected · detected language{' '}
                          <strong>{preview.language ?? '—'}</strong>
                          {preview.month ? ` · ${preview.month}/${preview.year ?? '—'}` : ''}
                        </span>
                        <div className="admin-preview__toolbar-actions">
                          <button
                            type="button"
                            className="btn btn--ghost btn--small"
                            onClick={() => {
                              const all: Record<string, boolean> = {};
                              previewDevotions.forEach((item) => {
                                all[item.date] = true;
                              });
                              setCheckedDates(all);
                            }}
                          >
                            Select all
                          </button>
                          <button type="button" className="btn btn--ghost btn--small" onClick={() => setCheckedDates({})}>
                            Clear
                          </button>
                        </div>
                      </div>

                      <div className="admin-preview__list">
                        {previewDevotions.map((item) => (
                          <label className="admin-preview__item" key={`${item.date}-${item.language}`}>
                            <input
                              type="checkbox"
                              checked={checkedDates[item.date] ?? false}
                              onChange={(event) =>
                                setCheckedDates((current) => ({ ...current, [item.date]: event.target.checked }))
                              }
                            />
                            <span className="admin-preview__date">{item.date}</span>
                            <span className="admin-preview__title">
                              <strong>{item.title}</strong>
                              <small>
                                {item.read_verse}
                                {' · '}
                                {item.blocks.length} blocks ({item.blocks.map((block) => block.type[0].toUpperCase()).join('')})
                              </small>
                            </span>
                            <span className="admin-preview__lang">{item.language}</span>
                          </label>
                        ))}
                      </div>

                      <div className="admin-editor__actions">
                        <button type="button" className="btn btn--gold" onClick={runImport} disabled={importing || selectedCount === 0}>
                          {importing
                            ? 'Importing…'
                            : imported
                              ? `Import again (${selectedCount} selected)`
                              : `Import selected (${selectedCount})`}
                        </button>
                        <span className="small-note">Import is safe to repeat: the same date and language is updated, not doubled.</span>
                      </div>
                    </>
                  ) : (
                    <p className="small-note">No devotions were found in this file.</p>
                  )}
                </>
              )}

              {preview.kind === 'editors_message' && (
                <>
                  {previewEditor ? (
                    <>
                      <div className="admin-preview__editor">
                        <p className="eyebrow">
                          EDITOR'S MESSAGE · {previewEditor.month_year ?? 'month missing'} · {previewEditor.language}
                        </p>
                        <h3>{previewEditor.title || "From the Editor's Desk"}</h3>
                        {previewEditor.quote && (
                          <blockquote>
                            {previewEditor.quote} {previewEditor.quote_reference && <cite>{previewEditor.quote_reference}</cite>}
                          </blockquote>
                        )}
                        {previewEditor.content.split(/\n\s*\n/).map((paragraph, index) => (
                          <p key={index}>{paragraph}</p>
                        ))}
                      </div>
                      <div className="admin-editor__actions">
                        <button type="button" className="btn btn--gold" onClick={runImport} disabled={importing}>
                          {importing ? 'Importing…' : imported ? "Import again" : "Import editor's message"}
                        </button>
                      </div>
                    </>
                  ) : (
                    <p className="small-note">No editor's message was found in this file.</p>
                  )}
                </>
              )}
            </>
          )}
        </div>
      )}

      <div className="admin-card">
        <div className="admin-editor__head">
          <div>
            <p className="eyebrow">UPLOAD HISTORY</p>
            <h2>Recent uploads</h2>
          </div>
          <button type="button" className="btn btn--ghost btn--small" onClick={loadHistory} disabled={historyLoading}>
            Refresh
          </button>
        </div>

        {historyLoading && <p className="small-note">Loading uploads…</p>}

        {!historyLoading && history.length === 0 && <p className="small-note">No files uploaded yet.</p>}

        {history.length > 0 && (
          <div className="admin-table-wrap">
            <table className="admin-table admin-table--uploads">
              <thead>
                <tr>
                  <th>File</th>
                  <th>Kind</th>
                  <th>Detected</th>
                  <th>Status</th>
                  <th>Uploaded</th>
                  <th />
                </tr>
              </thead>
              <tbody>
                {history.map((upload) => (
                  <tr key={upload.id} className={preview?.id === upload.id ? 'is-selected' : ''}>
                    <td>
                      <strong>{upload.original_name}</strong>
                      <small>#{upload.id}</small>
                    </td>
                    <td>{upload.kind === 'devotions' ? 'Devotions' : "Editor's message"}</td>
                    <td>
                      {upload.language ?? '—'}
                      {upload.month ? ` · ${upload.month}/${upload.year ?? '—'}` : ''}
                    </td>
                    <td>
                      <span className={`admin-status ${upload.status === 'failed' ? 'is-missing' : upload.status === 'imported' ? 'is-done' : ''}`}>
                        {upload.status === 'imported' && <IconCheck size={12} />} {upload.status}
                      </span>
                    </td>
                    <td>{formatWhen(upload.created_at)}</td>
                    <td>
                      <button type="button" className="btn btn--outline btn--small" onClick={() => viewUpload(upload.id)}>
                        View
                      </button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>
    </div>
  );
}

function describeImport(summary: ImportSummary): string {
  if (summary.editors_message) {
    const { month_year, language, created } = summary.editors_message;
    return `Editor's message ${month_year} (${language}) ${created ? 'imported' : 'updated'}. Public pages show it at once.`;
  }

  const parts = [
    `Imported ${summary.devotions ?? 0} devotions: ${summary.created ?? 0} new, ${summary.updated ?? 0} updated.`,
  ];

  if ((summary.skipped ?? 0) > 0) {
    parts.push(`${summary.skipped} skipped.`);
  }

  if (summary.warnings && summary.warnings.length > 0) {
    parts.push(summary.warnings.join(' '));
  }

  parts.push('Public pages show the change at once.');

  return parts.join(' ');
}
