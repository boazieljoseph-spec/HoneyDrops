import { useEffect, useState } from 'react';
import { api, assetUrl, errorMessage, type EditorMessage, type EditorMessageIndexItem } from '../api';
import { monthYearLabel } from '../date';
import { languageLabel, useLanguage } from '../language';
import { Reveal } from '../parallax';
import { PageHero } from '../components/PageHero';
import { DropMark } from '../components/Logo';

export function EditorsDeskPage() {
  const { language, languages, setLanguageCode } = useLanguage();
  const [list, setList] = useState<EditorMessageIndexItem[]>([]);
  const [selected, setSelected] = useState('');
  const [message, setMessage] = useState<EditorMessage | null>(null);
  const [state, setState] = useState<'loading' | 'ready' | 'empty' | 'error'>('loading');
  const [error, setError] = useState('');

  useEffect(() => {
    let active = true;

    api
      .editorMessages()
      .then((items) => {
        if (!active) return;
        setList(items);

        if (items.length === 0) {
          setState('empty');
        } else {
          setSelected((previous) => previous || items[0].month_year);
        }
      })
      .catch((err) => {
        if (!active) return;
        setError(errorMessage(err));
        setState('error');
      });

    return () => {
      active = false;
    };
  }, []);

  useEffect(() => {
    if (!selected) {
      return undefined;
    }

    let active = true;
    setState('loading');

    api
      .editorMessage(selected, language.code)
      .catch(() => api.editorMessage(selected, 'en'))
      .then((data) => {
        if (!active) return;
        setMessage(data);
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
  }, [selected, language.code]);

  const parts = message ? monthYearLabel(message.month_year) : monthYearLabel(selected || 'DEC2026');
  const requestedNative = message ? languageLabel(languages, message.requested_language) : '';
  const usedNative = message ? languageLabel(languages, message.language) : '';

  return (
    <>
      <PageHero eyebrow="FROM THE EDITORS" title="Letters for" accent="the journey.">
        <p>
          A monthly word from Samuel Premraj and Manjula Premraj to every reader of Honey Drops — a little encouragement for
          the road ahead.
        </p>
      </PageHero>

      <section className="section letter-section">
        <div className="container letter-layout">
          <aside className="letter-aside">
            <Reveal>
              <figure className="photo-frame photo-frame--tall">
                <img src={assetUrl('/images/editors-desk.jpg')} alt="Hands folded in prayer over an open Bible" loading="lazy" />
                <span className="photo-frame__label">
                  <DropMark size={26} />
                  <span>
                    <small>FROM THE EDITORS</small>
                    <strong>Samuel Premraj &amp; Manjula Premraj</strong>
                  </span>
                </span>
              </figure>
            </Reveal>

            {list.length > 0 && (
              <div className="letter-controls">
                <label className="select-field">
                  <span>CHOOSE A LETTER</span>
                  <select value={selected} onChange={(event) => setSelected(event.target.value)}>
                    {list.map((item) => {
                      const label = monthYearLabel(item.month_year);
                      return (
                        <option key={item.month_year} value={item.month_year}>
                          {label.month} {label.year}
                        </option>
                      );
                    })}
                  </select>
                </label>

                <div className="letter-langs" role="group" aria-label="Letter language">
                  <span>READ IN</span>
                  {languages.map((item) => (
                    <button
                      key={item.code}
                      type="button"
                      lang={item.code}
                      className={item.code === (message?.requested_language ?? language.code) ? 'is-active' : ''}
                      onClick={() => setLanguageCode(item.code)}
                    >
                      {item.native_name}
                    </button>
                  ))}
                </div>
              </div>
            )}
          </aside>

          <div className="letter-main">
            {state === 'loading' && (
              <div className="state-card state-card--paper">
                <div className="spinner" aria-hidden="true" />
                <p>Opening the letter…</p>
              </div>
            )}

            {state === 'empty' && (
              <div className="state-card state-card--paper">
                <h2>No letters yet.</h2>
                <p>The next letter from the editors will be shared here.</p>
              </div>
            )}

            {state === 'error' && (
              <div className="state-card state-card--paper">
                <h2>The letter could not be loaded.</h2>
                <p>{error}</p>
              </div>
            )}

            {state === 'ready' && message && (
              <Reveal>
                <article className="letter-paper" lang={message.language}>
                  <p className="eyebrow">
                    FROM THE EDITOR'S DESK · {parts.month.toUpperCase()} {parts.year}
                  </p>
                  <h1 className="letter-paper__title">{message.title || `A letter for ${parts.month}`}</h1>

                  {message.quote && (
                    <blockquote className="letter-quote letter-quote--paper">
                      <p>“{message.quote}”</p>
                      {message.quote_reference && <cite>{message.quote_reference}</cite>}
                    </blockquote>
                  )}

                  {message.is_fallback && (
                    <div className="reader__notice" role="status">
                      <span>
                        This letter is not yet available in <strong>{requestedNative}</strong>. Showing the {usedNative}{' '}
                        version.
                      </span>
                      {message.language !== language.code && (
                        <button type="button" className="text-link" onClick={() => setLanguageCode(message.language)}>
                          Read in {usedNative}
                        </button>
                      )}
                    </div>
                  )}

                  <div className="letter-paper__body">
                    {message.paragraphs.map((paragraph, index) => (
                      <p key={index}>{paragraph}</p>
                    ))}
                  </div>

                  <footer className="letter-paper__sign">
                    <span className="monogram">SP</span>
                    <span className="monogram monogram--gold">MP</span>
                    <div>
                      <strong>Samuel Premraj &amp; Manjula Premraj</strong>
                      <small>Editors, Honey Drops · El-Shaddai Literature Ministries, Chennai</small>
                    </div>
                  </footer>
                </article>
              </Reveal>
            )}
          </div>
        </div>
      </section>
    </>
  );
}
