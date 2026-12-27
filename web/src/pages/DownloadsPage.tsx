import { useCallback, useEffect, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import { api, errorMessage, type DownloadItem, type DownloadMeta } from '../api';
import { MONTHS, fileSize } from '../date';
import { useLanguage } from '../language';
import { Reveal } from '../parallax';
import { PageHero } from '../components/PageHero';
import { IconArrow, IconDownload } from '../components/icons';

function DownloadCard({ file, index }: { file: DownloadItem; index: number }) {
  return (
    <Reveal delay={Math.min(index * 35, 240)}>
      <a className="download-card" href={file.url} download={file.filename}>
        <span className="download-card__icon">
          <IconDownload size={18} />
        </span>
        <span className="download-card__info">
          <strong>
            {file.month_name} {file.year}
          </strong>
          <small>
            {file.filename} · {fileSize(file.size)}
          </small>
        </span>
        <IconArrow size={16} />
      </a>
    </Reveal>
  );
}

type LookupQuery = { year: number; month: number; language: string };

export function DownloadsPage() {
  const { languages, language } = useLanguage();
  const currentYear = new Date().getFullYear();
  const [items, setItems] = useState<DownloadItem[]>([]);
  const [meta, setMeta] = useState<DownloadMeta>({ years: [], languages: [] });
  const [state, setState] = useState<'loading' | 'ready' | 'error'>('loading');
  const [error, setError] = useState('');

  const [lookupMonth, setLookupMonth] = useState(new Date().getMonth() + 1);
  const [lookupYear, setLookupYear] = useState(currentYear - 1);
  const [lookupLang, setLookupLang] = useState(language.code);
  const [lookupState, setLookupState] = useState<'loading' | 'ready' | 'error'>('loading');
  const [lookupItems, setLookupItems] = useState<DownloadItem[]>([]);
  const [lookupError, setLookupError] = useState('');
  const [lookupQuery, setLookupQuery] = useState<LookupQuery | null>(null);
  const lookupRequest = useRef(0);

  useEffect(() => {
    let active = true;

    api
      .downloads({ year: currentYear })
      .then((response) => {
        if (!active) return;
        setItems(response.data);
        setMeta(response.meta);
        setState('ready');
      })
      .catch((err) => {
        if (!active) return;
        setError(errorMessage(err));
        setState('error');
      });

    return () => {
      active = false;
    };
  }, [currentYear]);

  const runLookup = useCallback((month: number, year: number, lang: string) => {
    const requestId = ++lookupRequest.current;

    setLookupQuery({ year, month, language: lang });
    setLookupState('loading');
    setLookupError('');

    api
      .downloads({ year, month, language: lang })
      .then((response) => {
        if (requestId !== lookupRequest.current) return;
        setLookupItems(response.data);
        setLookupState('ready');
      })
      .catch((err) => {
        if (requestId !== lookupRequest.current) return;
        setLookupError(errorMessage(err));
        setLookupItems([]);
        setLookupState('error');
      });
  }, []);

  useEffect(() => {
    runLookup(lookupMonth, lookupYear, lookupLang);
  }, [lookupMonth, lookupYear, lookupLang, runLookup]);

  useEffect(() => {
    if (meta.years.length > 0 && !meta.years.includes(lookupYear)) {
      setLookupYear(meta.years[meta.years.length - 1]);
    }
  }, [meta.years, lookupYear]);

  const yearOptions = (meta.years.length > 0 ? meta.years : [lookupYear]).slice().reverse();
  const lookupLanguage = languages.find((item) => item.code === lookupLang);
  const lookupLanguageLabel = lookupLanguage
    ? lookupLanguage.name === lookupLanguage.native_name
      ? lookupLanguage.name
      : `${lookupLanguage.name} (${lookupLanguage.native_name})`
    : lookupLang.toUpperCase();
  const lookupMonthName = lookupQuery ? MONTHS[lookupQuery.month - 1] : '';
  const archiveRange =
    meta.years.length > 0 ? `${meta.years[0]} to ${meta.years[meta.years.length - 1]}` : 'older years';

  return (
    <>
      <PageHero eyebrow="DOWNLOADS" title="Take the word" accent="with you.">
        <p>
          Choose a language and a month to read the devotions as a clean PDF — for your phone, tablet or print. Every PDF is
          free to read and share.
        </p>
      </PageHero>

      <section className="section downloads-section">
        <div className="container">
          <div className="download-lookup">
            <div className="download-lookup__head">
              <p className="eyebrow">PAST ISSUES</p>
              <h2 className="download-group__title">Find a PDF from a past year</h2>
              <p className="small-note">
                Choose a month, year and language to see that PDF. Archive PDFs run from {archiveRange}.
              </p>
            </div>

            <div className="download-lookup__form">
              <label className="lookup-field">
                <span>Month</span>
                <select value={lookupMonth} onChange={(event) => setLookupMonth(Number(event.target.value))}>
                  {MONTHS.map((name, index) => (
                    <option key={name} value={index + 1}>
                      {name}
                    </option>
                  ))}
                </select>
              </label>
              <label className="lookup-field">
                <span>Year</span>
                <select value={lookupYear} onChange={(event) => setLookupYear(Number(event.target.value))}>
                  {yearOptions.map((year) => (
                    <option key={year} value={year}>
                      {year}
                    </option>
                  ))}
                </select>
              </label>
              <label className="lookup-field lookup-field--language">
                <span>Language</span>
                <select value={lookupLang} onChange={(event) => setLookupLang(event.target.value)}>
                  {languages.map((item) => (
                    <option key={item.code} value={item.code}>
                      {item.name} · {item.native_name}
                    </option>
                  ))}
                </select>
              </label>
            </div>

            {lookupState === 'loading' && <p className="small-note download-lookup__hint">Searching the archive…</p>}

            {lookupState === 'error' && (
              <p className="form-error download-lookup__hint" role="alert">
                {lookupError}
              </p>
            )}

            {lookupState === 'ready' && lookupQuery && (
              <div className="download-lookup__result">
                {lookupItems.length > 0 ? (
                  <>
                    <p className="small-note">
                      {lookupItems.length} {lookupItems.length === 1 ? 'PDF' : 'PDFs'} found for {lookupMonthName}{' '}
                      {lookupQuery.year} in {lookupLanguageLabel}.
                    </p>
                    <div className="download-grid">
                      {lookupItems.map((file, index) => (
                        <DownloadCard key={file.url} file={file} index={index} />
                      ))}
                    </div>
                  </>
                ) : (
                  <div className="download-empty">
                    <p>
                      No PDF is available for {lookupMonthName} {lookupQuery.year} in {lookupLanguageLabel}. Try another
                      month, year or language. Archive PDFs run from {archiveRange}.
                    </p>
                  </div>
                )}
              </div>
            )}
          </div>

          {state === 'loading' && <p className="small-note">Loading this year's PDFs…</p>}

          {state === 'error' && (
            <div className="empty-state">
              <h3>The downloads could not be loaded.</h3>
              <p>{error}</p>
            </div>
          )}

          {state === 'ready' && (
            <>
              <div className="download-year-head">
                <div>
                  <p className="eyebrow">CURRENT YEAR · {currentYear}</p>
                  <h2 className="download-group__title">This year's PDFs</h2>
                </div>
                <span className="download-group__count">
                  {items.length} {items.length === 1 ? 'PDF' : 'PDFs'} · {currentYear}
                </span>
              </div>

              {languages.map((item) => {
                const files = items
                  .filter((file) => file.language === item.code)
                  .sort((a, b) => b.month - a.month);

                return (
                  <div className={`download-group download-group--${item.code}`} key={item.code}>
                    <div className="download-group__head">
                      <div>
                        <p className="eyebrow">{item.name.toUpperCase()}</p>
                        <h3 className="download-group__title">{item.native_name}</h3>
                      </div>
                      <span className="download-group__count">
                        {files.length > 0 ? `${files.length} ${files.length === 1 ? 'PDF' : 'PDFs'}` : 'Coming soon'}
                      </span>
                    </div>

                    {files.length > 0 ? (
                      <div className="download-grid">
                        {files.map((file, index) => (
                          <DownloadCard key={file.url} file={file} index={index} />
                        ))}
                      </div>
                    ) : (
                      <div className="download-empty">
                        <p>
                          PDFs in {item.name} for {currentYear} are coming soon. Until then you can read the daily devotion
                          online — it appears in English when a translation is not ready yet.
                        </p>
                        <Link to="/devotions/today" className="btn btn--outline btn--small">
                          Read today's devotion <IconArrow size={15} />
                        </Link>
                      </div>
                    )}
                  </div>
                );
              })}
            </>
          )}
        </div>
      </section>
    </>
  );
}
