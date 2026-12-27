import { useCallback, useEffect, useState } from 'react';
import { MONTHS, parseISO, todayISO, weekdayName } from '../date';
import { useLanguage } from '../language';
import { adminApi, validationMessages, type AdminBlock, type AdminBlockType, type AdminDevotion, type AdminMonthRow } from './adminApi';
import { IconChevronLeft, IconChevronRight } from '../components/icons';

const EMPTY_BLOCK: AdminBlock = { type: 'paragraph', body: '' };

export function AdminDevotions() {
  const { languages } = useLanguage();
  const now = parseISO(todayISO());

  const [year, setYear] = useState(now.getFullYear());
  const [month, setMonth] = useState(now.getMonth() + 1);
  const [rows, setRows] = useState<AdminMonthRow[]>([]);
  const [listLoading, setListLoading] = useState(true);
  const [listError, setListError] = useState('');

  const [date, setDate] = useState(todayISO());
  const [lang, setLang] = useState('en');
  const [record, setRecord] = useState<AdminDevotion | null>(null);
  const [formLoading, setFormLoading] = useState(false);
  const [readVerse, setReadVerse] = useState('');
  const [title, setTitle] = useState('');
  const [verse, setVerse] = useState('');
  const [blocks, setBlocks] = useState<AdminBlock[]>([{ ...EMPTY_BLOCK }]);
  const [saving, setSaving] = useState(false);
  const [translating, setTranslating] = useState(false);
  const [saveMessage, setSaveMessage] = useState('');
  const [formErrors, setFormErrors] = useState<string[]>([]);

  const loadList = useCallback((targetYear: number, targetMonth: number) => {
    setListLoading(true);
    setListError('');

    adminApi
      .month(targetYear, targetMonth)
      .then((list) => setRows(list))
      .catch((error) => setListError(validationMessages(error).join(' ')))
      .finally(() => setListLoading(false));
  }, []);

  useEffect(() => {
    loadList(year, month);
  }, [year, month, loadList]);

  useEffect(() => {
    let active = true;
    setFormLoading(true);
    setSaveMessage('');
    setFormErrors([]);

    adminApi
      .devotion(date, lang)
      .then((data) => {
        if (!active) return;
        setRecord(data);
        setReadVerse(data.read_verse);
        setTitle(data.title);
        setVerse(data.verse);
        setBlocks(data.blocks.length > 0 ? data.blocks : [{ ...EMPTY_BLOCK }]);
      })
      .catch((error) => {
        if (!active) return;
        setRecord(null);
        setFormErrors(validationMessages(error));
      })
      .finally(() => {
        if (active) setFormLoading(false);
      });

    return () => {
      active = false;
    };
  }, [date, lang]);

  const shiftMonth = (delta: number) => {
    let nextMonth = month + delta;
    let nextYear = year;

    if (nextMonth < 1) {
      nextMonth = 12;
      nextYear -= 1;
    } else if (nextMonth > 12) {
      nextMonth = 1;
      nextYear += 1;
    }

    setYear(nextYear);
    setMonth(nextMonth);
  };

  const updateBlock = (index: number, patch: Partial<AdminBlock>) => {
    setBlocks((current) => current.map((block, i) => (i === index ? { ...block, ...patch } : block)));
  };

  const moveBlock = (index: number, direction: -1 | 1) => {
    setBlocks((current) => {
      const target = index + direction;

      if (target < 0 || target >= current.length) {
        return current;
      }

      const copy = [...current];
      const [item] = copy.splice(index, 1);
      copy.splice(target, 0, item);
      return copy;
    });
  };

  const save = async () => {
    setSaving(true);
    setSaveMessage('');
    setFormErrors([]);

    const payloadBlocks = blocks
      .map((block) => ({ type: block.type, body: block.body.trim() }))
      .filter((block) => block.body !== '');

    if (payloadBlocks.length === 0) {
      setFormErrors(['Add at least one block with text.']);
      setSaving(false);
      return;
    }

    try {
      const response = record?.exists
        ? await adminApi.updateDevotion(date, {
            language: lang,
            read_verse: readVerse,
            title,
            verse,
            blocks: payloadBlocks,
          })
        : await adminApi.createDevotion({
            date,
            language: lang,
            read_verse: readVerse,
            title,
            verse,
            blocks: payloadBlocks,
          });

      setRecord(response.data);
      setReadVerse(response.data.read_verse);
      setTitle(response.data.title);
      setVerse(response.data.verse);
      setBlocks(response.data.blocks.length > 0 ? response.data.blocks : [{ ...EMPTY_BLOCK }]);
      setSaveMessage(`${response.message} Public pages show the change at once.`);
      loadList(year, month);

      const savedMonth = parseISO(date).getMonth() + 1;
      const savedYear = parseISO(date).getFullYear();

      if (savedMonth !== month || savedYear !== year) {
        setYear(savedYear);
        setMonth(savedMonth);
      }
    } catch (error) {
      setFormErrors(validationMessages(error));
    } finally {
      setSaving(false);
    }
  };

  const translateFromEnglish = async () => {
    setTranslating(true);
    setFormErrors([]);
    setSaveMessage('');
    try {
      const draft = await adminApi.translateDevotion(date, lang);
      setReadVerse(draft.read_verse);
      setTitle(draft.title);
      setVerse(draft.verse);
      setBlocks(draft.blocks.length > 0 ? draft.blocks : [{ ...EMPTY_BLOCK }]);
      setSaveMessage('Translation draft ready. Review the fields below, then save it when it is correct.');
    } catch (error) {
      setFormErrors(validationMessages(error));
    } finally {
      setTranslating(false);
    }
  };

  const langName = languages.find((item) => item.code === lang)?.name ?? lang.toUpperCase();

  return (
    <div className="admin-devotions">
      <div className="admin-card">
        <div className="admin-month__nav">
          <button type="button" className="icon-btn" aria-label="Previous month" onClick={() => shiftMonth(-1)}>
            <IconChevronLeft size={16} />
          </button>
          <div className="admin-month__label">
            <span>EDITING MONTH</span>
            <strong>
              {MONTHS[month - 1]} {year}
            </strong>
          </div>
          <button type="button" className="icon-btn" aria-label="Next month" onClick={() => shiftMonth(1)}>
            <IconChevronRight size={16} />
          </button>
        </div>

        {listError && <div className="admin-alert admin-alert--error">{listError}</div>}

        <div className="admin-table-wrap">
          <table className="admin-table">
            <thead>
              <tr>
                <th>Date</th>
                {languages.map((item) => (
                  <th key={item.code}>{item.name}</th>
                ))}
              </tr>
            </thead>
            <tbody>
              {rows.map((row) => (
                <tr key={row.date} className={row.date === date ? 'is-selected' : ''}>
                  <td>
                    <button
                      type="button"
                      className="admin-date-btn"
                      onClick={() => {
                        setDate(row.date);
                      }}
                    >
                      <strong>{parseISO(row.date).getDate()}</strong>
                      <small>
                        {weekdayName(row.date).slice(0, 3)} · {row.date}
                      </small>
                    </button>
                  </td>
                  {row.languages.map((language) => {
                    const active = row.date === date && language.code === lang;
                    return (
                      <td key={language.code}>
                        <button
                          type="button"
                          className={`admin-lang-chip ${language.exists ? 'is-done' : 'is-missing'} ${active ? 'is-active' : ''}`}
                          title={language.title ?? 'No translation yet'}
                          onClick={() => {
                            setDate(row.date);
                            setLang(language.code);
                          }}
                        >
                          {language.exists ? `✓ ${language.title ? language.title.slice(0, 30) : 'Saved'}` : '+ Add'}
                        </button>
                      </td>
                    );
                  })}
                </tr>
              ))}
            </tbody>
          </table>
        </div>

        {!listLoading && rows.length === 0 && (
          <p className="small-note">No devotions for this month yet. Choose a date in the form below to add the first one.</p>
        )}
        {listLoading && <p className="small-note">Loading month…</p>}
      </div>

      <div className="admin-card admin-editor">
        <div className="admin-editor__head">
          <div>
            <p className="eyebrow">INSERT OR UPDATE BY PUBLISHED DATE</p>
            <h2>{record?.exists ? 'Edit devotion' : 'Add a new devotion'}</h2>
          </div>
          <span className={`admin-status ${record?.exists ? 'is-done' : 'is-missing'}`}>
            {record?.exists ? 'Saved translation' : 'Not saved yet'}
          </span>
        </div>

        {formErrors.length > 0 && (
          <div className="admin-alert admin-alert--error" role="alert">
            {formErrors.map((message) => (
              <p key={message}>{message}</p>
            ))}
          </div>
        )}

        {saveMessage && (
          <div className="admin-alert admin-alert--ok" role="status">
            {saveMessage}
          </div>
        )}

        <div className="admin-grid-2">
          <label className="admin-field">
            <span>Published date</span>
            <input type="date" value={date} onChange={(event) => setDate(event.target.value || date)} />
          </label>
          <label className="admin-field">
            <span>Language</span>
            <select value={lang} onChange={(event) => setLang(event.target.value)}>
              {languages.map((item) => (
                <option key={item.code} value={item.code}>
                  {item.name} — {item.native_name}
                </option>
              ))}
            </select>
          </label>
        </div>

        {record?.source === 'legacy_fallback' && (
          <p className="admin-hint">
            Loaded from the English legacy entry. Saving creates a new {langName} translation.{' '}
            {lang === 'en' ? 'English edits are also copied back to the old daily_devotion table.' : 'English content is not changed.'}
          </p>
        )}
        {record?.source === 'translation' && (
          <p className="admin-hint">
            {lang === 'en' ? 'English edits are also copied back to the old daily_devotion table. ' : ''}
            {record.updated_at ? `Last updated ${new Date(record.updated_at).toLocaleString()}.` : ''}
          </p>
        )}
        {lang !== 'en' && (
          <div className="admin-editor__actions">
            <button type="button" className="btn btn--outline" onClick={translateFromEnglish} disabled={translating || formLoading || saving}>
              {translating ? 'Translating…' : `Translate English draft to ${langName}`}
            </button>
            <span className="small-note">Creates an editable draft. It does not save or publish until you press Save.</span>
          </div>
        )}
        {formLoading && <p className="small-note">Loading the entry for {date}…</p>}

        <label className="admin-field">
          <span>Read verse</span>
          <input
            type="text"
            value={readVerse}
            placeholder="Read: Isaiah 9:1-7"
            onChange={(event) => setReadVerse(event.target.value)}
          />
          <small>“Read:” is added automatically when it is missing.</small>
        </label>

        <label className="admin-field">
          <span>Title</span>
          <input
            type="text"
            value={title}
            required
            placeholder="JESUS' NAME ABOVE ALL NAMES"
            onChange={(event) => setTitle(event.target.value)}
          />
        </label>

        <label className="admin-field">
          <span>Verse</span>
          <textarea
            rows={3}
            value={verse}
            placeholder="“… And He will be called Wonderful Counselor, Mighty God …” — Isaiah 9:6"
            onChange={(event) => setVerse(event.target.value)}
          />
        </label>

        <div className="admin-blocks">
          <div className="admin-blocks__head">
            <span>Paragraphs and prayer</span>
            <small>Each block is one paragraph on the reader page. Add as many as you need.</small>
          </div>

          {blocks.map((block, index) => (
            <div className="admin-block" key={index}>
              <div className="admin-block__top">
                <span className="admin-block__number">{index + 1}</span>
                <select
                  value={block.type}
                  aria-label={`Block ${index + 1} type`}
                  onChange={(event) => updateBlock(index, { type: event.target.value as AdminBlockType })}
                >
                  <option value="paragraph">Paragraph</option>
                  <option value="prayer">Prayer</option>
                  <option value="heading">Heading</option>
                </select>
                <div className="admin-block__tools">
                  <button type="button" className="icon-btn" aria-label="Move block up" disabled={index === 0} onClick={() => moveBlock(index, -1)}>
                    ↑
                  </button>
                  <button
                    type="button"
                    className="icon-btn"
                    aria-label="Move block down"
                    disabled={index === blocks.length - 1}
                    onClick={() => moveBlock(index, 1)}
                  >
                    ↓
                  </button>
                  <button
                    type="button"
                    className="icon-btn icon-btn--danger"
                    aria-label="Remove block"
                    disabled={blocks.length === 1}
                    onClick={() => setBlocks((current) => current.filter((_, i) => i !== index))}
                  >
                    ✕
                  </button>
                </div>
              </div>
              <textarea
                rows={block.type === 'heading' ? 2 : 5}
                value={block.body}
                aria-label={`Block ${index + 1} text`}
                placeholder={block.type === 'prayer' ? 'Dear Lord, … Amen.' : 'Write the paragraph here.'}
                onChange={(event) => updateBlock(index, { body: event.target.value })}
              />
            </div>
          ))}

          <div className="admin-blocks__add">
            <button type="button" className="btn btn--outline btn--small" onClick={() => setBlocks((current) => [...current, { type: 'paragraph', body: '' }])}>
              + Paragraph
            </button>
            <button type="button" className="btn btn--outline btn--small" onClick={() => setBlocks((current) => [...current, { type: 'prayer', body: '' }])}>
              + Prayer
            </button>
            <button type="button" className="btn btn--outline btn--small" onClick={() => setBlocks((current) => [...current, { type: 'heading', body: '' }])}>
              + Heading
            </button>
          </div>
        </div>

        <div className="admin-editor__actions">
          <button type="button" className="btn btn--gold" onClick={save} disabled={saving || formLoading}>
            {saving ? 'Saving…' : record?.exists ? 'Update devotion' : 'Save new devotion'}
          </button>
          <span className="small-note">
            {record?.exists ? `Updates ${langName} for ${date}.` : `Inserts ${langName} for ${date}.`}
          </span>
        </div>
      </div>
    </div>
  );
}
